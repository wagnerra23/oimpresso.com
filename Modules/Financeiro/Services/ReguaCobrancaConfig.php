<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Financeiro\AntecedenciaDoLembrete;
use Illuminate\Support\Facades\DB;

/**
 * Configuração POR NEGÓCIO da régua de cobrança (US-FIN-071 · UC-FLX-29).
 *
 * Mora em `business.common_settings['financeiro_regua_cobranca']` — o JSON que o núcleo já usa
 * para liga/desliga por negócio (mesmo padrão de `Modules\Arquivos\Services\AvisoTitularCanais`).
 * Nada de tabela nova.
 *
 * **Default = DESLIGADA.** Nenhum cliente recebe lembrete até o negócio ligar: ligar é ato
 * consciente, não efeito colateral de deploy. Dias padrão 1/5/15 após o vencimento.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` é argumento explícito.
 */
class ReguaCobrancaConfig implements AntecedenciaDoLembrete
{
    public const CHAVE = 'financeiro_regua_cobranca';

    public const DIAS_PADRAO = [1, 5, 15];

    public const CHAVE_ETAPAS = 'financeiro_regua_etapas';

    public const CHAVE_SO_MENSALIDADE = 'financeiro_regua_so_mensalidade';

    public const ACOES = ['aviso', 'tarefa_ligar', 'caso_dono'];

    public const MODELOS = ['lembrete', 'atraso', 'conversar'];

    /** Etapa acima de um ano é digitação errada, não régua: fica de fora. */
    public const DIAS_MAXIMO = 365;

    /** Teto da antecedência da fatura: o mesmo da janela do Pix Automático (10 dias). */
    public const ANTECEDENCIA_MAXIMA = 10;

    /**
     * `dias` = etapas DEPOIS do vencimento (padrão 1/5/15). `dias_antes` = avisos ANTES do
     * vencimento (US-FIN-033) — **vazio por padrão**: negócio que já tem a régua ligada não passa
     * a mandar aviso novo aos clientes por efeito de deploy; ele escolhe os dias.
     *
     * `whatsapp` = também avisa por WhatsApp, pelo canal marcado "atende cobrança" (US-FIN-033 ·
     * US-RB-059). **Desligado por padrão**, pelo mesmo motivo do `dias_antes`. O e-mail segue sempre
     * ligado com a régua; quem escolhe só um canal é o cliente (`contacts.canal_cobranca`).
     *
     * `ao_emitir` = manda a cobrança ao cliente assim que ela é emitida (boleto ou Pix), pelos mesmos
     * canais (US-RB-060). **Desligado por padrão.** Independe de `ativo`: a empresa pode querer mandar
     * o boleto ao emitir sem ligar os lembretes.
     *
     * @return array{ativo: bool, dias: list<int>, dias_antes: list<int>, whatsapp: bool, ao_emitir: bool}
     */
    public function de(int $businessId): array
    {
        $config = $this->ler($businessId)[self::CHAVE] ?? [];

        return [
            'ativo' => (bool) ($config['ativo'] ?? false),
            'dias' => $this->lista($config['dias'] ?? self::DIAS_PADRAO) ?: self::DIAS_PADRAO,
            'dias_antes' => $this->lista($config['dias_antes'] ?? []),
            'whatsapp' => filter_var($config['whatsapp'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'ao_emitir' => filter_var($config['ao_emitir'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * A tela de configuração (/business/settings) grava os dias como o texto digitado,
     * "1, 5, 15"; `definir()` grava lista. As duas formas valem.
     *
     * @return list<int>
     */
    private function lista(mixed $brutos): array
    {
        if (is_string($brutos)) {
            $brutos = preg_split('/[^0-9]+/', $brutos, -1, PREG_SPLIT_NO_EMPTY);
        }
        $dias = array_values(array_unique(array_filter(
            array_map('intval', (array) $brutos),
            fn (int $d) => $d > 0 && $d <= self::DIAS_MAXIMO
        )));
        sort($dias);

        return $dias;
    }

    /**
     * @param  list<int>|null  $dias
     * @param  list<int>|null  $diasAntes
     * @return array{ativo: bool, dias: list<int>, dias_antes: list<int>, whatsapp: bool, ao_emitir: bool}
     */
    public function definir(int $businessId, bool $ativo, ?array $dias = null, ?array $diasAntes = null, ?bool $whatsapp = null, ?bool $aoEmitir = null): array
    {
        $atual = $this->de($businessId);
        $settings = $this->ler($businessId);
        $settings[self::CHAVE] = [
            'ativo' => $ativo,
            'dias' => $dias ?? $atual['dias'],
            'dias_antes' => $diasAntes ?? $atual['dias_antes'],
            'whatsapp' => $whatsapp ?? $atual['whatsapp'],
            'ao_emitir' => $aoEmitir ?? $atual['ao_emitir'],
        ];

        DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($settings)]);

        return $this->de($businessId);
    }

    /**
     * Etapas declaradas uma a uma (régua de atraso de mensalidade), em
     * `common_settings['financeiro_regua_etapas']` — chave PRÓPRIA, fora da que a aba Financeiro da
     * tela de configuração grava inteira, para salvar a tela não apagar as etapas.
     *
     * **Ausente = null = a régua de sempre** (`dias`/`dias_antes`/`whatsapp`), sem mudar nada para
     * quem já usa. Cada etapa: `fase` antes|apos, `dias`, `canais` (whatsapp|email), `modelo`
     * (lembrete|atraso|conversar), `acao` (aviso|tarefa_ligar|caso_dono) e `responsavel_user_id`
     * opcional. Etapa inválida fica de fora; lista sem nenhuma válida = null.
     *
     * @return list<array{fase: string, dias: int, canais: list<string>, modelo: string, acao: string, responsavel_user_id: ?int}>|null
     */
    public function etapas(int $businessId): ?array
    {
        $brutas = $this->ler($businessId)[self::CHAVE_ETAPAS] ?? null;
        if (! is_array($brutas)) {
            return null;
        }
        $etapas = [];
        $vistas = [];
        foreach ($brutas as $e) {
            $e = (array) $e;
            $fase = ($e['fase'] ?? 'apos') === 'antes' ? 'antes' : 'apos';
            $dias = (int) ($e['dias'] ?? 0);
            $acao = in_array($e['acao'] ?? 'aviso', self::ACOES, true) ? (string) ($e['acao'] ?? 'aviso') : null;
            $canais = array_values(array_intersect(['whatsapp', 'email'], (array) ($e['canais'] ?? [])));
            if ($dias <= 0 || $dias > self::DIAS_MAXIMO || $acao === null || isset($vistas[$fase.$dias])
                || ($acao === 'aviso' && $canais === []) || ($acao !== 'aviso' && $fase === 'antes')) {
                continue;
            }
            $vistas[$fase.$dias] = true;
            $modelo = (string) ($e['modelo'] ?? '');
            $etapas[] = [
                'fase' => $fase,
                'dias' => $dias,
                'canais' => $acao === 'aviso' ? $canais : [],
                'modelo' => in_array($modelo, self::MODELOS, true) ? $modelo : ($fase === 'antes' ? 'lembrete' : 'atraso'),
                'acao' => $acao,
                'responsavel_user_id' => (int) ($e['responsavel_user_id'] ?? 0) ?: null,
            ];
        }

        return $etapas === [] ? null : $etapas;
    }

    /**
     * Dias entre o primeiro lembrete e o vencimento ({@see AntecedenciaDoLembrete}). 0 com a régua
     * desligada (o padrão) ou sem etapa `antes`. Passa do teto? Vale o teto: a fatura não nasce
     * semanas antes por um número digitado errado.
     */
    public function antecedencia(int $businessId): int
    {
        $config = $this->de($businessId);
        if (! $config['ativo']) {
            return 0;
        }
        $etapas = $this->etapas($businessId);
        $dias = $etapas === null
            ? $config['dias_antes']
            : array_column(array_filter($etapas, fn (array $e) => $e['fase'] === 'antes'), 'dias');

        return $dias === [] ? 0 : min(self::ANTECEDENCIA_MAXIMA, max($dias));
    }

    /**
     * Só lembra a mensalidade nascida da recorrência nesta empresa (`fin_titulos.origem = recurring`, sem a marca
     * `migrado_da_empresa` no metadata). Desligada por padrão.
     * Para a empresa que recebeu títulos antigos de outra (`empresa:migrar`), ainda cobrados por outro sistema.
     * Em chave própria, como as etapas: salvar a tela de configuração não a apaga.
     */
    public function soMensalidade(int $businessId): bool
    {
        return (bool) ($this->ler($businessId)[self::CHAVE_SO_MENSALIDADE] ?? false);
    }

    /** Grava (ou, com null, apaga) as etapas. Não liga a régua: `ativo` segue em {@see self::definir()}. */
    public function definirEtapas(int $businessId, ?array $etapas): void
    {
        $settings = $this->ler($businessId);
        if ($etapas === null) {
            unset($settings[self::CHAVE_ETAPAS]);
        } else {
            $settings[self::CHAVE_ETAPAS] = array_values($etapas);
        }
        DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($settings)]);
    }

    /** @return array<string, mixed> */
    private function ler(int $businessId): array
    {
        $bruto = DB::table('business')->where('id', $businessId)->value('common_settings');
        $settings = is_string($bruto) ? json_decode($bruto, true) : null;

        return is_array($settings) ? $settings : [];
    }
}
