<?php

declare(strict_types=1);

namespace Basalto\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Verbindung einer Site zum Formularschutz Echto: Adresse des Prüfdienstes, Site-Schlüssel (öffentlich, steht im
 * Widget) und Secret (verschlüsselt, nie in Props oder Protokoll). Welche Formulare Echto prüft, sagt das Formular
 * selbst (`spam: honeypot, timing, echto`).
 *
 * @property int $id
 * @property int $site_id
 * @property bool $enabled
 * @property string $endpoint
 * @property string $site_key
 * @property string $secret
 * @property ?int $updated_by
 * @property ?CarbonImmutable $created_at
 * @property ?CarbonImmutable $updated_at
 */
final class EchtoConnection extends Model
{
    protected $fillable = ['site_id', 'enabled', 'endpoint', 'site_key', 'secret', 'updated_by'];

    protected $hidden = ['secret'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'secret' => 'encrypted', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Ob ein Secret gespeichert ist — ohne es zu entschlüsseln. */
    public function hasSecret(): bool
    {
        $raw = $this->getRawOriginal('secret');

        return is_string($raw) && $raw !== '';
    }
}
