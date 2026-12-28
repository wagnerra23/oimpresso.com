<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\System;
use App\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Regras que valem para o sistema inteiro, mudadas pela equipe da plataforma em /situacao. Nascem como
 * em `config/acesso.php` (desligadas); o que estiver definido no servidor continua mandando.
 */
final class RegrasDaPlataforma
{
    private const CHAVE = 'acesso_regras_da_plataforma';

    /** chave => valor desligado. O tipo do valor é o tipo aceito. */
    public const PADRAO = [
        'senha_em_todo_cadastro' => false,
        'pacote_confere_dependencia' => false,
        'pagina_de_situacao' => false,
        'conector_por_minuto_empresa' => 0,
        'guardar_auditoria_meses' => 0,
        'app_versao_minima' => '',
        'fila_em_rodizio' => false,
        'guarda_apos_contrato_dias' => 0,
    ];

    public function vale(string $regra): bool
    {
        return (bool) $this->valor($regra);
    }

    public function valor(string $regra): bool|int|string
    {
        return $this->doServidor($regra) ?: $this->gravadas()[$regra];
    }

    /** O valor vindo do ambiente do servidor, quando há; a tela mostra e não deixa mudar. */
    private function doServidor(string $regra): bool|int|string
    {
        $v = config('acesso.'.$regra);

        return match (true) {
            is_bool(self::PADRAO[$regra]) => (bool) $v,
            is_int(self::PADRAO[$regra]) => (int) $v,
            default => trim((string) $v),
        };
    }

    /** @return array<string, bool|int|string> */
    private function gravadas(): array
    {
        $gravadas = Cache::remember(self::CHAVE, 60, function (): array {
            try {
                return (array) json_decode((string) System::getProperty(self::CHAVE), true);
            } catch (QueryException) {
                return []; // instalação sem a tabela: tudo desligado
            }
        });

        return array_filter(array_intersect_key($gravadas, self::PADRAO), fn ($v, $k) => gettype($v) === gettype(self::PADRAO[$k]), ARRAY_FILTER_USE_BOTH) + self::PADRAO;
    }

    /** @return array<int, array{chave: string, valor: bool|int|string, do_servidor: bool}> */
    public function paraATela(): array
    {
        return array_map(fn (string $k) => ['chave' => $k, 'valor' => $this->valor($k), 'do_servidor' => (bool) $this->doServidor($k)], array_keys(self::PADRAO));
    }

    /** @param  array<string, bool|int|string>  $novas */
    public function salvar(User $quem, array $novas): void
    {
        $antes = $this->gravadas();
        $depois = array_merge($antes, array_intersect_key($novas, self::PADRAO));
        $linha = System::query()->updateOrCreate(['key' => self::CHAVE], ['value' => json_encode($depois)]);
        Cache::forget(self::CHAVE);
        app(RegistroDeAcesso::class)->mudou($linha, 'regra_da_plataforma_alterada', $antes, $depois, (int) $quem->business_id);
    }
}
