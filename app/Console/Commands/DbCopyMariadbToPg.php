<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\CopiesDatabaseTables;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Copia os dados do MariaDB para um PostgreSQL que JÁ tem o esquema migrado
 * (php artisan migrate --database=pgsql_target). Só LÊ do MariaDB; escreve só no destino.
 * Recusa destino com dados, copia tudo numa transação e confere contagens e conteúdo ANTES de
 * confirmar: qualquer diferença desfaz tudo.
 */
class DbCopyMariadbToPg extends Command
{
    use CopiesDatabaseTables;

    protected $signature = 'db:copy-mariadb-to-pg
        {--from=mariadb : Conexão de origem (MariaDB)}
        {--to=pgsql_target : Conexão de destino (Postgres, esquema já migrado e vazio)}
        {--chunk=500 : Linhas por lote}
        {--dry-run : Só mostra o que seria copiado, sem escrever nada}';

    protected $description = 'Copia os dados do MariaDB para um Postgres já migrado (confere contagens e conteúdo)';

    /** Colunas cujo conteúdo é conferido linha a linha, além da contagem. */
    private const CONTENT_CHECK = [
        'users' => ['name', 'email', 'password'],
        'customers' => ['name', 'phone'],
        'whatsapp_messages' => ['external_id', 'body'],
    ];

    private int $nulBytes = 0;

    public function handle(): int
    {
        $from = (string) $this->option('from');
        $to = (string) $this->option('to');
        $dry = (bool) $this->option('dry-run');

        if (! in_array(DB::connection($from)->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->error("A origem '{$from}' precisa ser MariaDB/MySQL.");

            return self::FAILURE;
        }

        if (DB::connection($to)->getDriverName() !== 'pgsql') {
            $this->error("O destino '{$to}' precisa ser PostgreSQL.");

            return self::FAILURE;
        }

        // No MariaDB é preciso dizer o banco: sem isso a lista traz tabelas de todos os bancos visíveis.
        $tables = $this->orderedTables($from, DB::connection($from)->getDatabaseName());
        $this->info('Origem: '.DB::connection($from)->getDatabaseName().'  →  Destino: '.DB::connection($to)->getDatabaseName().($dry ? '  (dry-run)' : ''));

        foreach ($tables as $table) {
            if (! Schema::connection($to)->hasTable($table)) {
                $this->error("A tabela '{$table}' não existe no destino. Rode antes: php artisan migrate --database={$to} --force");

                return self::FAILURE;
            }

            if (DB::connection($to)->table($table)->exists()) {
                $this->error("O destino já tem dados em '{$table}'. Esta cópia só roda em banco vazio (nada foi alterado).");

                return self::FAILURE;
            }
        }

        if ($dry) {
            foreach ($tables as $table) {
                $this->line(sprintf('  %-28s %d linhas', $table, DB::connection($from)->table($table)->count()));
            }
            $this->info('Dry-run: nada foi escrito.');

            return self::SUCCESS;
        }

        $target = DB::connection($to);

        try {
            // O Postgres não deixa desligar as chaves estrangeiras sem superusuário: vale a ordem pai → filho.
            $target->transaction(function () use ($tables, $from, $to, $target) {
                foreach ($tables as $table) {
                    $this->line(sprintf('  %-28s %d linhas copiadas', $table, $this->copyTable($from, $target, $table)));
                }

                if (! $this->verify($from, $to, $tables) || ! $this->verifyContent($from, $to, $tables)) {
                    throw new RuntimeException('a conferência não bateu');
                }
            });
        } catch (\Throwable $e) {
            // Só a primeira linha: a mensagem completa do banco traria dados de clientes para a tela.
            $this->error('Falhou e foi desfeito (o destino ficou como estava): '.mb_substr(strtok($e->getMessage(), "\n"), 0, 200));

            return self::FAILURE;
        }

        // Fora da transação de propósito: setval não é desfeito por rollback, então só roda se tudo passou.
        $this->resetSequences($target, $tables);

        if ($this->nulBytes > 0) {
            $this->warn("{$this->nulBytes} byte(s) nulo(s) removido(s) de textos (o Postgres não aceita).");
        }

        return self::SUCCESS;
    }

    private function copyTable(string $from, Connection $target, string $table): int
    {
        $sourceColumns = collect(Schema::connection($from)->getColumns($table));
        $targetColumns = collect(Schema::connection($target->getName())->getColumns($table))->keyBy('name');

        // Colunas geradas (ex.: leads.open_key, só do MariaDB) são calculadas pelo banco, não se copiam.
        $columns = $sourceColumns->filter(fn ($c) => empty($c['generation']))->pluck('name');
        $missing = $columns->reject(fn ($name) => $targetColumns->has($name));

        if ($missing->isNotEmpty()) {
            throw new RuntimeException("colunas de {$table} não existem no destino: ".$missing->implode(', '));
        }

        $booleans = $columns->filter(fn ($n) => $targetColumns[$n]['type_name'] === 'bool')->flip();
        $json = $columns->filter(fn ($n) => in_array($targetColumns[$n]['type_name'], ['json', 'jsonb'], true))->flip();
        $chunk = max(1, (int) $this->option('chunk'));
        $count = 0;

        $insert = function ($rows) use ($target, $table, $booleans, $json, &$count) {
            $batch = $rows->map(function ($row) use ($booleans, $json) {
                $row = (array) $row;

                foreach ($row as $column => $value) {
                    if ($value === null) {
                        continue;
                    }

                    if ($booleans->has($column)) {
                        $row[$column] = $value ? 'true' : 'false';
                    } elseif (is_string($value)) {
                        $row[$column] = $this->cleanText($value, $json->has($column));
                    }
                }

                return $row;
            })->all();

            $target->table($table)->insert($batch);
            $count += count($batch);
        };

        $query = DB::connection($from)->table($table)->select($columns->all());

        if ($columns->contains('id')) {
            $query->chunkById($chunk, $insert);
        } else {
            $query->get()->chunk($chunk)->each($insert);
        }

        return $count;
    }

    private function cleanText(string $value, bool $isJson): string
    {
        $value = str_replace("\0", '', $value, $raw);
        $escaped = 0;

        if ($isJson) {
            // Em JSON o byte nulo vem escrito como \u0000 (só conta se a barra não estiver escapada).
            $value = preg_replace('/(?<!\\\\)((?:\\\\\\\\)*)\\\\u0000/', '$1', $value, -1, $escaped) ?? $value;
        }

        $this->nulBytes += $raw + $escaped;

        return $value;
    }

    /** @param  list<string>  $tables */
    private function verifyContent(string $from, string $to, array $tables): bool
    {
        $ok = true;
        $removed = $this->nulBytes;

        foreach (array_intersect_key(self::CONTENT_CHECK, array_flip($tables)) as $table => $columns) {
            $hash = function (string $connection) use ($table, $columns): string {
                $context = hash_init('sha256');

                DB::connection($connection)->table($table)->select(['id', ...$columns])->chunkById(1000, function ($rows) use ($context) {
                    foreach ($rows as $row) {
                        $values = array_map(fn ($v) => $v === null ? null : $this->cleanText((string) $v, false), (array) $row);
                        hash_update($context, json_encode(array_values($values), JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                    }
                });

                return hash_final($context);
            };

            $same = $hash($from) === $hash($to);
            $ok = $ok && $same;
            $this->line(sprintf('  conteúdo de %-18s %s', $table, $same ? 'idêntico' : 'DIFERENTE'));
        }

        // A limpeza feita só para comparar não entra na contagem de bytes removidos.
        $this->nulBytes = $removed;

        return $ok;
    }

    /**
     * Os ids foram inseridos com o valor original, então o contador do Postgres continua no 1:
     * sem acertar, o primeiro cadastro novo daria "id repetido".
     *
     * @param  list<string>  $tables
     */
    private function resetSequences(Connection $target, array $tables): void
    {
        foreach ($tables as $table) {
            if (! Schema::connection($target->getName())->hasColumn($table, 'id')) {
                continue;
            }

            $sequence = $target->selectOne('select pg_get_serial_sequence(?, ?) as name', [$table, 'id'])->name;

            if ($sequence !== null) {
                $max = $target->table($table)->max('id');
                $target->select('select setval(?, ?, ?::boolean)', [$sequence, $max ?? 1, $max === null ? 'false' : 'true']);
            }
        }

        $this->info('Contadores de id (sequências) acertados.');
    }
}
