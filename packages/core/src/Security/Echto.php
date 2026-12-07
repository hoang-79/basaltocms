<?php

declare(strict_types=1);

namespace Basalto\Core\Security;

use Basalto\Core\Forms\FormDefinition;
use Basalto\Core\Forms\SpamGuard;
use Basalto\Core\Models\EchtoConnection;
use Basalto\Core\Models\Site;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Formularschutz Echto (echto.ch): Das Widget im Formular prüft im Browser, ob ein Mensch es abschickt, und legt ein
 * Token ins Feld `echto-token`. Beim Versand fragt Basalto mit diesem Token `POST /v1/verify` nach dem Urteil
 * (`pass`, `review`, `block`). Zu Echto gehen das Token, die Kennung des Formulars, die IP-Adresse und der User-Agent,
 * nie der Inhalt des Formulars.
 *
 * Das Widget bekommt ein eigenes Köderfeld (`echto_website`), weil sein vorgegebener Name dem Köderfeld des
 * {@see SpamGuard} gleicht.
 *
 * Abgewiesen wird wie in den Erweiterungen für WordPress, TYPO3 und Shopware: bei «block» und wenn das Token fehlt
 * (sonst käme jeder Automat durch, der das Feld weglässt). Ein anderer Zweifel und ein Ausfall von Echto lassen
 * durch, damit kein Mensch verloren geht. Antwortet Echto nicht innert zwei Sekunden, gilt das als Ausfall.
 */
final class Echto
{
    public const TOKEN = 'echto-token';

    public const DEFAULT_ENDPOINT = 'https://app.echto.ch';

    /** Grund, wenn das Token fehlt — dann sieht die Besucherin einen Hinweis statt einer stillen Abweisung. */
    public const MISSING = 'echto-token-fehlt';

    public const BLOCKED = 'echto-block';

    private const TIMEOUT_SECONDS = 2;

    /** Die eingeschaltete Verbindung der Site, sonst null. */
    public function connection(?Site $site): ?EchtoConnection
    {
        if ($site === null) {
            return null;
        }
        $connection = EchtoConnection::query()->where('site_id', $site->id)->first();

        return $connection !== null && $connection->enabled && $connection->site_key !== '' && $connection->hasSecret() ? $connection : null;
    }

    /** Ob Echto dieses Formular prüft: Das Formular verlangt es, und die Site hat eine eingeschaltete Verbindung. */
    public function protects(?Site $site, FormDefinition $form): bool
    {
        return $form->usesEchto() && $this->connection($site) !== null;
    }

    /** Das Widget mit Skript für das Formular — leer, wenn Echto es nicht prüft. */
    public function widget(?Site $site, FormDefinition $form, string $lang): string
    {
        $connection = $form->usesEchto() ? $this->connection($site) : null;
        if ($connection === null) {
            return '';
        }
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $endpoint = self::endpoint($connection->endpoint);

        return sprintf('<echto-widget site="%s" form="%s" endpoint="%s" lang="%s" honeypot="echto_website"><noscript><p class="form-hint">%s</p></noscript></echto-widget><script src="%s" defer></script>',
            $e($connection->site_key), $e($form->handle), $e($endpoint), $e($lang), $e(__('Dieses Formular prüft ohne Rätsel, ob ein Mensch es abschickt – dafür braucht es JavaScript.', [], $lang)),
            $e($endpoint.'/widget/v1/echto.js'));
    }

    /**
     * Null, wenn Echto die Einsendung annimmt oder nicht zuständig ist — sonst der Grund ({@see self::MISSING},
     * {@see self::BLOCKED}).
     */
    public function reason(Request $request, ?Site $site, FormDefinition $form): ?string
    {
        $connection = $form->usesEchto() ? $this->connection($site) : null;
        if ($connection === null) {
            return null;
        }
        $token = trim((string) $request->input(self::TOKEN, ''));
        if ($token === '') {
            return self::MISSING;
        }
        $verdict = $this->verify($connection, $token, $form->handle, $request->ip(), $request->userAgent());

        return $verdict === 'block' ? self::BLOCKED : null;
    }

    /** Das Urteil von Echto — «review», wenn Echto nicht, zu spät oder unlesbar antwortet. */
    public function verify(EchtoConnection $connection, string $token, string $form, ?string $ip, ?string $userAgent): string
    {
        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)->connectTimeout(self::TIMEOUT_SECONDS)->acceptJson()->withToken($connection->secret)
                ->post(self::endpoint($connection->endpoint).'/v1/verify', array_filter([
                    'token' => $token,
                    'form' => $form,
                    'remote_ip' => $ip,
                    'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 512) : null,
                ], static fn (?string $value): bool => $value !== null && $value !== ''));
        } catch (ConnectionException) {
            return 'review';
        } catch (Throwable $exception) {
            report($exception);

            return 'review';
        }
        $verdict = $response->successful() ? $response->json('verdict') : null;

        return in_array($verdict, ['pass', 'review', 'block'], true) ? $verdict : 'review';
    }

    /** Die Adresse des Prüfdienstes ohne Schrägstrich am Ende; leer heisst app.echto.ch. */
    public static function endpoint(?string $endpoint): string
    {
        $endpoint = rtrim(trim((string) $endpoint), '/');

        return $endpoint !== '' ? $endpoint : self::DEFAULT_ENDPOINT;
    }

    /** HTTPS, oder HTTP nur für eine lokale Entwicklungsumgebung (localhost, 127.0.0.1, *.test). */
    public static function acceptableEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        $local = in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test');

        return $parts['scheme'] === 'https' || ($parts['scheme'] === 'http' && $local);
    }
}
