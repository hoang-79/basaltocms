<?php

declare(strict_types=1);

namespace Basalto\Core\Http\Controllers;

use Basalto\Core\Activity\Recorder;
use Basalto\Core\Forms\FormCatalog;
use Basalto\Core\Forms\FormDefinition;
use Basalto\Core\Models\EchtoConnection;
use Basalto\Core\Models\Site;
use Basalto\Core\Policies\SitePolicy;
use Basalto\Core\Security\Echto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verwaltung › Sites › Formularschutz Echto — je Site Site-Schlüssel und Secret aus dem Konto bei Echto.
 * Nur Betreiber der Site und Besitzer/Verwaltung ihres Kontos ({@see SitePolicy::manageSso()}, dieselbe Gruppe wie
 * bei SSO, weil es um Schlüssel eines fremden Dienstes geht). Das Secret geht nie zurück an den Browser: Die Seite
 * erfährt nur, ob eines gespeichert ist; leer gelassen bleibt das gespeicherte. Das Protokoll hält fest, dass es
 * geändert wurde, nie den Wert.
 */
final class EchtoSettingsController
{
    private const SITE_KEY = '/^site_[a-z0-9]{8,64}$/';

    private const SECRET = '/^echto_sk_[A-Za-z0-9]{20,100}$/';

    public function __construct(private readonly Recorder $recorder) {}

    public function edit(Site $site, FormCatalog $catalog): Response
    {
        Gate::authorize('manageSso', $site);
        $connection = EchtoConnection::query()->where('site_id', $site->id)->first();

        return Inertia::render('core::Sites/Echto', [
            'site' => ['id' => $site->id, 'name' => $site->name, 'handle' => $site->handle],
            'connection' => [
                'configured' => $connection !== null,
                'enabled' => $connection === null || $connection->enabled,
                'endpoint' => $connection !== null ? $connection->endpoint : Echto::DEFAULT_ENDPOINT,
                'site_key' => $connection?->site_key,
                // Nur ob, nie was: das Secret bleibt auf dem Server
                'has_secret' => $connection !== null && $connection->hasSecret(),
                'updated_at' => $connection?->updated_at?->timezone($site->timezone)->format('d.m.Y, H:i'),
            ],
            'forms' => array_map(static fn (FormDefinition $form): array => [
                'handle' => $form->handle,
                'label' => $form->label($site->default_locale),
                'echto' => $form->usesEchto(),
            ], $catalog->all($site)),
            'update_url' => route('basalto.sites.echto.update', $site),
            'destroy_url' => route('basalto.sites.echto.destroy', $site),
            'back_url' => route('basalto.sites.edit', $site),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('manageSso', $site);
        $connection = EchtoConnection::query()->where('site_id', $site->id)->first();
        $validated = $request->validate([
            'enabled' => ['boolean'],
            'endpoint' => ['required', 'string', 'max:200', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Echto::acceptableEndpoint(rtrim((string) $value, '/'))) {
                    $fail(__('Die Adresse muss mit https:// beginnen (http:// nur für eine lokale Entwicklungsumgebung).'));
                }
            }],
            'site_key' => ['required', 'string', 'regex:'.self::SITE_KEY],
            'secret' => [$connection !== null && $connection->hasSecret() ? 'nullable' : 'required', 'string', 'regex:'.self::SECRET],
        ], [
            'site_key.regex' => __('Der Site-Schlüssel beginnt mit «site_» — im Konto bei Echto unter «Websites».'),
            'secret.regex' => __('Das Secret beginnt mit «echto_sk_» — im Konto bei Echto unter «Schlüssel».'),
        ], ['endpoint' => __('Adresse des Prüfdienstes'), 'site_key' => __('Site-Schlüssel'), 'secret' => __('Secret')]);

        $connection ??= new EchtoConnection(['site_id' => $site->id]);
        $before = $connection->exists ? $this->audit($connection) : null;
        $secret = is_string($validated['secret'] ?? null) && trim($validated['secret']) !== '' ? trim($validated['secret']) : null;
        $connection->fill([
            'enabled' => (bool) ($validated['enabled'] ?? false),
            'endpoint' => Echto::endpoint($validated['endpoint']),
            'site_key' => trim($validated['site_key']),
            'updated_by' => (int) $request->user()?->getAuthIdentifier() ?: null,
        ]);
        if ($secret !== null) {
            $connection->secret = $secret;
        }
        $connection->save();
        $this->recorder->record('echto.updated', $connection, $before, [...$this->audit($connection), 'secret_changed' => $secret !== null], $site);

        return back()->with('status', __('Formularschutz Echto für «:site» gespeichert.', ['site' => $site->name]));
    }

    public function destroy(Site $site): RedirectResponse
    {
        Gate::authorize('manageSso', $site);
        $connection = EchtoConnection::query()->where('site_id', $site->id)->firstOrFail();
        $this->recorder->record('echto.removed', $connection, $this->audit($connection), null, $site);
        $connection->delete();

        return back()->with('status', __('Formularschutz Echto für «:site» entfernt — Köderfeld, Zeit-Token und Prüfung im Browser bleiben.', ['site' => $site->name]));
    }

    /** @return array<string, mixed> Was ins Protokoll darf — nie das Secret. */
    private function audit(EchtoConnection $connection): array
    {
        return ['enabled' => $connection->enabled, 'endpoint' => $connection->endpoint, 'site_key' => $connection->site_key];
    }
}
