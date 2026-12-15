<?php

declare(strict_types=1);

namespace Basalto\Core\Database;

use Illuminate\Database\MariaDbConnection as LaravelMariaDbConnection;
use Override;

/**
 * Verbindung für den Treiber «mariadb», die Spaltenabfragen über MariaDbSchemaGrammar stellt.
 *
 * Sonst gleich wie die Verbindung von Laravel. Der CoreServiceProvider meldet sie mit Connection::resolverFor() an;
 * entfernen zusammen mit MariaDbSchemaGrammar (Begründung dort).
 */
final class MariaDbConnection extends LaravelMariaDbConnection
{
    #[Override]
    protected function getDefaultSchemaGrammar(): MariaDbSchemaGrammar
    {
        return new MariaDbSchemaGrammar($this);
    }
}
