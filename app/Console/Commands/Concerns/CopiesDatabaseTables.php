<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** O que os dois comandos de cópia entre bancos têm em comum: quais tabelas, em que ordem, e a conferência. */
trait CopiesDatabaseTables
{
    /** Dados efêmeros ou controlados pelo Laravel no destino: não se copiam. */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'failed_jobs'];

    /** @return list<string> tabelas em ordem de dependência (pai antes de filho) */
    private function orderedTables(string $from, ?string $schema = null): array
    {
        $names = collect(Schema::connection($from)->getTables($schema))
            ->pluck('name')
            ->reject(fn ($t) => in_array($t, self::SKIP, true))
            ->values()
            ->all();

        $deps = [];
        foreach ($names as $table) {
            $deps[$table] = collect(Schema::connection($from)->getForeignKeys($table))
                ->pluck('foreign_table')
                ->unique()
                ->reject(fn ($t) => $t === $table || ! in_array($t, $names, true))
                ->values()
                ->all();
        }

        $ordered = [];
        while ($deps !== []) {
            $ready = array_keys(array_filter($deps, fn ($d) => array_diff($d, $ordered) === []));

            if ($ready === []) {
                $ready = [array_key_first($deps)]; // ciclo: segue, as FKs ficam desligadas na cópia
            }

            foreach ($ready as $table) {
                $ordered[] = $table;
                unset($deps[$table]);
            }
        }

        return $ordered;
    }

    /** @param  list<string>  $tables */
    private function verify(string $from, string $to, array $tables): bool
    {
        $ok = true;
        $this->newLine();
        $this->info('Conferência (origem × destino):');

        foreach ($tables as $table) {
            $a = DB::connection($from)->table($table)->count();
            $b = DB::connection($to)->table($table)->count();
            $same = $a === $b;
            $ok = $ok && $same;
            $this->line(sprintf('  %-28s %8d %8d  %s', $table, $a, $b, $same ? 'ok' : 'DIFERENTE'));
        }

        $ok ? $this->info('Tudo conferido: as contagens batem.') : $this->error('Contagens diferentes — NÃO use o destino.');

        return $ok;
    }
}
