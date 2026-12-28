<?php

namespace Modules\Ponto\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Configuracao;

/**
 * Parâmetros CLT e de banco de horas do Ponto, por empresa.
 *
 * Decisão [W] 2026-12-15 ("Ponto pode editar sim"): a empresa ajusta, na tela de
 * Configurações, os parâmetros que dependem dela (acordo, convenção, política de RH).
 * Sem ajuste, vale o padrão de `config/pontowr2.php` — a apuração de quem nunca editou
 * fica idêntica à de antes.
 *
 * Só entram aqui os parâmetros de política da empresa, e cada um com a faixa que a lei
 * permite: a tela não deixa afrouxar o que a CLT fixa (ex.: tolerância acima de 5 min por
 * marcação, Art. 58 §1º; interjornada abaixo de 11 h, Art. 66). REP, AFD, imutabilidade,
 * hash e eSocial são do sistema e seguem só leitura. A hora noturna ficta (52min30s) é
 * fixada pela lei (Art. 73 §1º) e também fica de fora.
 *
 * Registrado como `scoped` no PontoServiceProvider: o cache por instância é limpo a cada
 * request e a cada job da fila, então um worker longo não lê valor velho.
 *
 * Tier 0 (ADR 0093): toda leitura filtra por business_id explícito.
 */
class ParametrosDaEmpresa
{
    /** chave => [tipo, mínimo, máximo] */
    public const EDITAVEIS = [
        'clt.tolerancia_minutos_por_marcacao'     => ['int', 0, 5],
        'clt.tolerancia_maxima_diaria_minutos'    => ['int', 0, 10],
        'clt.interjornada_minima_horas'           => ['int', 11, 24],
        'clt.intrajornada_minima_minutos'         => ['int', 30, 240],
        'clt.adicional_noturno_percentual'        => ['int', 20, 100],
        'clt.limite_he_diaria_horas'              => ['int', 0, 2],
        'clt.adicional_he_percentual'             => ['int', 50, 200],
        'clt.adicional_dsr_percentual'            => ['int', 100, 200],
        'banco_horas.habilitado'                  => ['bool', null, null],
        'banco_horas.prazo_compensacao_meses'     => ['int', 1, 12],
        'banco_horas.saldo_maximo_horas'          => ['int', 0, 1000],
        'banco_horas.saldo_minimo_horas'          => ['int', -1000, 0],
        'banco_horas.multiplicador_credito'       => ['float', 1, 2],
        'banco_horas.multiplicador_debito'        => ['float', 1, 2],
        'banco_horas.converter_he_em_bh_default'  => ['bool', null, null],
        // Funções novas da gestão de pessoas (2026-12-24): nascem desligadas, a empresa liga.
        'banco_horas.feriado_vira_folga'          => ['bool', null, null],
        'banco_horas.lancar_do_ponto'             => ['bool', null, null],
        'banco_horas.vence_no_prazo'              => ['bool', null, null],
        'apuracao.conta_nova'                     => ['bool', null, null],
        'apuracao.automatica'                     => ['bool', null, null],
        'marcacao.aceita_offline'                 => ['bool', null, null],
        'aprovacao.por_outra_pessoa'              => ['bool', null, null],
    ];

    /** Só funcionam sobre a conta nova do dia: ligar uma destas sem a conta nova não faria nada. */
    public const PEDEM_CONTA_NOVA = ['banco_horas.lancar_do_ponto', 'apuracao.automatica'];

    /** Regras que podem mudar por loja (acordo ou sindicato diferente). As outras são da empresa. */
    public const POR_LOJA = [
        'clt.tolerancia_minutos_por_marcacao', 'clt.tolerancia_maxima_diaria_minutos', 'clt.interjornada_minima_horas', 'clt.intrajornada_minima_minutos',
        'clt.adicional_noturno_percentual', 'clt.limite_he_diaria_horas', 'clt.adicional_he_percentual', 'clt.adicional_dsr_percentual',
        'banco_horas.habilitado', 'banco_horas.multiplicador_credito', 'banco_horas.multiplicador_debito', 'banco_horas.converter_he_em_bh_default', 'banco_horas.feriado_vira_folga',
    ];

    /** @var array<int, array<string, string>> */
    private array $cache = [];

    /** Loja cuja regra está valendo agora; null = a da empresa. */
    private ?int $loja = null;

    /** Roda `$acao` com as regras da loja (o que ela não mudou segue a empresa) e volta ao que era. */
    public function naLoja(?int $loja, \Closure $acao): mixed
    {
        $antes = $this->loja;
        $this->loja = $loja;
        try {
            return $acao();
        } finally {
            $this->loja = $antes;
        }
    }

    /** Na linha gravada, a regra da loja leva o número dela depois do `@`. */
    private function chaveGravada(string $chave): string
    {
        return $this->loja !== null && in_array($chave, self::POR_LOJA, true) ? "{$chave}@{$this->loja}" : $chave;
    }

    /** Valor vigente para a empresa: o que ela gravou, senão o padrão do sistema. */
    public function valor(int $businessId, string $chave, mixed $seFaltar = null): mixed
    {
        // `$seFaltar` é o padrão que cada consumidor já usava quando a chave falta no config —
        // mantém o comportamento de antes mesmo com config incompleto.
        $padrao = config('pontowr2.' . $chave, $seFaltar);
        $tipo = self::EDITAVEIS[$chave][0] ?? null;
        if ($tipo === null) {
            return $padrao;
        }

        $gravados = $this->gravados($businessId);
        $gravado = $gravados[$this->chaveGravada($chave)] ?? $gravados[$chave] ?? null;

        return $gravado === null ? $padrao : self::converte($tipo, $gravado);
    }

    public function contaNova(int $businessId): bool
    {
        return (bool) $this->valor($businessId, 'apuracao.conta_nova', false);
    }

    /** Bloco (`clt` ou `banco_horas`) com os valores vigentes da empresa, para a tela. */
    public function bloco(int $businessId, string $bloco): array
    {
        $vals = (array) config('pontowr2.' . $bloco, []);
        foreach (array_keys(self::EDITAVEIS) as $chave) {
            [$b, $k] = explode('.', $chave, 2);
            if ($b === $bloco) {
                $vals[$k] = $this->valor($businessId, $chave);
            }
        }

        return $vals;
    }

    /** Chaves que a empresa mudou (para a tela marcar "ajustado pela empresa"). */
    public function ajustadas(int $businessId): array
    {
        $sufixo = $this->loja !== null ? "@{$this->loja}" : '';

        return array_values(array_filter(array_keys(self::EDITAVEIS), fn ($c) => isset($this->gravados($businessId)[$c . $sufixo])));
    }

    /**
     * Grava os valores enviados. Valor igual ao padrão do sistema apaga o ajuste (volta a
     * seguir o padrão). Só chaves de EDITAVEIS; o resto é ignorado. Devolve as chaves mudadas.
     */
    public function salvar(int $businessId, array $valores, ?int $usuarioId): array
    {
        $mudou = [];
        DB::transaction(function () use ($businessId, $valores, $usuarioId, &$mudou) {
            foreach ($valores as $chave => $valor) {
                if (! isset(self::EDITAVEIS[$chave]) || ($this->loja !== null && ! in_array($chave, self::POR_LOJA, true))) {
                    continue;
                }
                $tipo = self::EDITAVEIS[$chave][0];
                $novo = self::converte($tipo, (string) $valor);
                $atual = $this->valor($businessId, $chave);
                if ($novo == $atual) {
                    continue;
                }
                $mudou[] = $chave;
                // Na loja, o padrão é a regra da empresa: valor igual ao dela apaga o ajuste da loja.
                $padrao = $this->loja !== null ? $this->naLoja(null, fn () => $this->valor($businessId, $chave)) : config('pontowr2.' . $chave);
                $gravada = $this->chaveGravada($chave);
                // SUPERADMIN: filtro explícito por business_id; o scope de sessão não vale no cron/fila.
                $q = Configuracao::withoutGlobalScopes()->where('business_id', $businessId)->where('chave', $gravada);
                if ($novo == $padrao) {
                    $q->delete();
                    continue;
                }
                $linha = $q->first() ?? new Configuracao(['business_id' => $businessId, 'chave' => $gravada]);
                $linha->business_id = $businessId;
                $linha->valor = self::texto($tipo, $novo);
                $linha->atualizado_por = $usuarioId;
                $linha->save();
            }
        });
        unset($this->cache[$businessId]);

        if ($mudou) {
            Log::info('ponto.configuracao.salva', ['business_id' => $businessId, 'user_id' => $usuarioId, 'chaves' => $mudou]);
        }

        return $mudou;
    }

    private function gravados(int $businessId): array
    {
        // Cache por empresa dentro da requisição (não é fallback: a leitura sempre acontece uma vez).
        return $this->cache[$businessId] ??= Schema::hasTable('ponto_configuracoes')
            // SUPERADMIN: filtro explícito por business_id; o scope de sessão não vale no cron/fila.
            ? Configuracao::withoutGlobalScopes()->where('business_id', $businessId)
                ->pluck('valor', 'chave')->all()
            : [];
    }

    private static function converte(string $tipo, string $v): mixed
    {
        return match ($tipo) {
            'bool'  => in_array(strtolower($v), ['1', 'true', 'sim'], true),
            'float' => (float) $v,
            default => (int) $v,
        };
    }

    private static function texto(string $tipo, mixed $v): string
    {
        return match ($tipo) {
            'bool'  => $v ? '1' : '0',
            default => (string) $v,
        };
    }
}
