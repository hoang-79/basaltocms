<?php

declare(strict_types=1);

namespace Basalto\Core\Database;

use Illuminate\Database\Schema\Grammars\MariaDbGrammar;
use Override;

/**
 * Spaltenabfrage für MariaDB mit der Korrektur aus laravel/framework#62870 (Zweig 13.x, nach 13.46.0 gemergt).
 *
 * Seit 13.46.0 meldet Laravel JSON-Spalten in MariaDB als «json» und erkennt sie über eine Unterabfrage auf
 * information_schema.check_constraints. In 13.46.0 bezieht sich diese Unterabfrage auf die Spalten der äusseren Abfrage;
 * MariaDB kann sie dann nicht auf eine Tabelle eingrenzen und liest für jede longtext-Spalte die Check-Constraints aller
 * Datenbanken des Servers. Gemessen am 15.12.2026 mit 73 Datenbanken: 0,9 s statt 1 ms je Aufruf. Basalto fragt Spalten
 * zur Laufzeit für viele Tabellen ab (Site-Transfer, Löschen und Archivieren von Konten, Umzug von Instanzen,
 * Zurücksetzen der Demo). Mit festen Werten für Datenbank und Tabelle bleibt die Abfrage schnell, das Ergebnis gleich.
 *
 * Entfernen, sobald die installierte Fassung von laravel/framework die Korrektur enthält; MariaDbSchemaGrammarTest meldet
 * das. Dann auch MariaDbConnection und den Aufruf von Connection::resolverFor() im CoreServiceProvider entfernen.
 */
final class MariaDbSchemaGrammar extends MariaDbGrammar
{
    /**
     * Wortgleich mit compileColumns() von laravel/framework 13.x nach #62870.
     *
     * @param  string|null  $schema
     * @param  string  $table
     */
    #[Override]
    public function compileColumns($schema, $table): string
    {
        $isJson = "c.data_type = 'longtext' and exists (select 1 from information_schema.check_constraints k "
            .'where k.constraint_schema = %1$s and k.table_name = %2$s '
            ."and k.check_clause = concat('json_valid(`', replace(c.column_name, '`', '``'), '`)'))";

        return sprintf(
            "select c.column_name as `name`, if({$isJson}, 'json', c.data_type) as `type_name`, "
            ."if({$isJson}, 'json', c.column_type) as `type`, "
            .'c.collation_name as `collation`, c.is_nullable as `nullable`, '
            .'c.column_default as `default`, c.column_comment as `comment`, '
            .'c.generation_expression as `expression`, c.extra as `extra` '
            .'from information_schema.columns c where c.table_schema = %1$s and c.table_name = %2$s '
            .'order by c.ordinal_position asc',
            $schema ? $this->quoteString($schema) : 'schema()',
            $this->quoteString($table)
        );
    }
}
