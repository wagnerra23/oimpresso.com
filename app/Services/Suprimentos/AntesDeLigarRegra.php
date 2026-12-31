<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Business;
use App\Contracts\Compras\Alcada;
use App\Contracts\Compras\CustoMedio;
use App\Services\Loja\RegrasDaLoja;
use App\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Quem cuida da plataforma liga as regras de compra, estoque e fabricação empresa por empresa (US-ESTOQUE-015). Antes de
 * ligar, confere nos dados da empresa quem perderia algo que usa hoje: essa regra fica desligada e diz o motivo. A empresa
 * vem por parâmetro, nunca da sessão. Fica registrado quem mudou, quando e o que era antes.
 */
final class AntesDeLigarRegra
{
    public const REGISTRO = 'regras_de_suprimentos';

    /** Regra que guarda um número: rótulo, tipo do campo e se liga sem ele. */
    public const VALORES = [
        'receber_ate_o_pedido' => ['rotulo' => 'Tolerância em %', 'tipo' => 'numero', 'obrigatorio' => false],
        'recontar_acima_de' => ['rotulo' => 'Limite em % do saldo', 'tipo' => 'numero', 'obrigatorio' => true],
        'bloquear_ate_conferir' => ['rotulo' => 'Compras a partir de', 'tipo' => 'data', 'obrigatorio' => true],
        'periodo_fechado_ate' => ['rotulo' => 'Fechado até', 'tipo' => 'data', 'obrigatorio' => true],
        'desmontar_aparelho' => ['rotulo' => '1 = quem pede também aprova', 'tipo' => 'numero', 'obrigatorio' => false],
        'impostos_fora_do_custo' => ['rotulo' => 'Soma: 1 ICMS, 2 PIS e Cofins, 4 IPI', 'tipo' => 'numero', 'obrigatorio' => true],
        'papel_em_kg' => ['rotulo' => 'Diferença aceita na balança, em % (vazio = 4)', 'tipo' => 'numero', 'obrigatorio' => false],
        'casco_na_venda' => ['rotulo' => 'Dias para trazer a peça velha (0 = sem prazo; vazio = 30)', 'tipo' => 'numero', 'obrigatorio' => false],
    ];

    /** Até onde olhar para dizer que alguém trabalha com aquilo hoje. */
    private const DIAS = 90;

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Empresas com alguma regra ligada; com `$busca`, as que têm esse número ou nome. @return list<array<string, mixed>> */
    public function empresas(string $busca = ''): array
    {
        $busca = trim($busca);

        return array_values(Business::query()->where('is_active', 1)->orderBy('name')
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('id', ctype_digit($busca) ? (int) $busca : 0)->orWhere('name', 'like', '%'.addcslashes($busca, '%_\\').'%')))
            ->when($busca === '', fn ($q) => $q->where('common_settings', 'like', '%"'.RegrasDeSuprimentos::GRUPO.'":{%'))
            ->limit(20)->pluck('id')->map(fn ($id) => $this->empresa((int) $id))->all());
    }

    /** @return array<string, mixed> */
    public function empresa(int $businessId): array
    {
        $motivos = $this->motivos($businessId);
        $avisos = $this->avisos($businessId);

        return [
            'id' => $businessId,
            'nome' => (string) DB::table('business')->where('id', $businessId)->value('name'),
            'regras' => array_map(fn (string $regra, string $efeito) => [
                'chave' => $regra, 'efeito' => $efeito, 'valor' => $this->regras->valor($businessId, $regra), 'campo' => self::VALORES[$regra] ?? null,
                'motivo' => $motivos[$regra] ?? null, 'aviso' => $avisos[$regra] ?? null,
            ], array_keys(RegrasDeSuprimentos::REGRAS), RegrasDeSuprimentos::REGRAS),
            'mudou_em' => DB::table('activity_log')->where('log_name', self::REGISTRO)->where('business_id', $businessId)->max('created_at'),
        ];
    }

    /** O que fica desligado e por quê. @return array<string, string> */
    public function motivos(int $businessId): array
    {
        // Sem quem confira, a mercadoria nova ficaria presa para sempre.
        $motivos = $this->temConferencia($businessId) ? [] : ['bloquear_ate_conferir' => 'Ligue antes a conferência no recebimento: sem ela, ninguém consegue liberar a mercadoria comprada.'];
        $sem = $this->usamOCustoSemPermissao($businessId);
        if ($sem === []) {
            return $motivos;
        }
        $nomes = self::nomes($sem);

        return $motivos + ['custo_so_para_quem_ve' => (count($sem) === 1 ? "{$nomes} lançou" : "{$nomes} lançaram").' compra, pedido, devolução, estoque inicial, transferência, ajuste ou cotação nos últimos '.self::DIAS
            .' dias sem a permissão de ver preço de compra, e a regra esconderia o custo ou fecharia a tela. Dê antes a permissão a quem precisa dele.'];
    }

    /**
     * Liga ou desliga uma regra e guarda o que era antes. A que tem motivo contra não liga.
     *
     * @param  bool|int|null  $valor  nulo ou falso = desligar
     */
    public function mudar(int $businessId, string $regra, bool|int|null $valor, ?User $quem): void
    {
        $valor = $valor === false ? null : $valor;
        $antes = $this->regras->valor($businessId, $regra);
        if ($valor === $antes) {
            return;
        }
        $campo = self::VALORES[$regra] ?? null;
        if ($valor !== null) {
            if ($campo === null) {
                $valor = true;
            } elseif ($valor === true && $campo['obrigatorio']) {
                throw new DomainException("Preencha antes: {$campo['rotulo']}.");
            } elseif ($campo['tipo'] === 'data' && ! checkdate(intdiv((int) $valor, 100) % 100, (int) $valor % 100, intdiv((int) $valor, 10000))) {
                throw new DomainException('A data não existe.');
            }
            if ($antes === null && isset($this->motivos($businessId)[$regra])) {
                throw new DomainException($this->motivos($businessId)[$regra]);
            }
        }
        if ($valor === null && $regra === 'conferencia_no_recebimento' && $this->regras->ligada($businessId, 'bloquear_ate_conferir') && ! $this->temConferencia($businessId, false)) {
            throw new DomainException('Desligue antes a regra que segura a mercadoria até a conferência: sem conferir, ela ficaria presa.');
        }
        DB::transaction(function () use ($businessId, $regra, $valor, $antes, $quem): void {
            $this->regras->definir($businessId, $regra, $valor);
            DB::table('activity_log')->insert([
                'log_name' => self::REGISTRO, 'description' => $valor === null ? 'regra_desligada' : 'regra_ligada', 'subject_type' => Business::class, 'subject_id' => $businessId,
                'business_id' => $businessId, 'causer_type' => $quem === null ? null : User::class, 'causer_id' => $quem?->id,
                'properties' => json_encode(['regra' => $regra, 'antes' => $antes, 'depois' => $valor]), 'created_at' => now(), 'updated_at' => now(),
            ]);
            // O custo médio parou de aprender enquanto esteve desligado: religado, recomeça do que há hoje no estoque.
            if ($regra === 'custo_medio_movel' && $antes === null && app()->bound(CustoMedio::class)) {
                app(CustoMedio::class)->recomecar($businessId);
            }
        });
    }

    /** A conferência no recebimento liga por três lugares, os mesmos de `InspecaoDoRecebimento::ativa`. */
    private function temConferencia(int $businessId, bool $peloEstoque = true): bool
    {
        $gerais = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);

        return ($peloEstoque && $this->regras->ligada($businessId, 'conferencia_no_recebimento')) || (bool) ($gerais['compras_inspecao_recebimento'] ?? false)
            || app(RegrasDaLoja::class)->ligada($businessId, 'qualidade_no_recebimento');
    }

    /** O que vale saber antes de ligar, sem impedir. @return array<string, string> */
    private function avisos(int $businessId): array
    {
        $semLucro = $this->ativosSem($businessId, 'view_purchase_price', ['profit_loss_report.view', 'view_product_stock_value']);

        return array_filter([
            'custo_so_para_quem_ve' => $semLucro === [] ? null : 'Deixam de ver lucro e valor do estoque, porque revelam o custo: '.self::nomes($semLucro).'.',
            'fechar_o_mes' => ($ate = app(FechamentoMensal::class)->daEmpresa($businessId)) === null ? null : 'A empresa fechou até '.Carbon::createFromFormat('!Ymd', (string) $ate)?->format('d/m/Y').': desligar solta esse fechamento.',
            'cambio_na_compra' => DB::table('business')->where('id', $businessId)->value('purchase_in_diff_currency') ? null : 'Esta empresa não compra em outra moeda: ligar não muda nada.',
            'compra_dentro_da_alcada' => app()->bound(Alcada::class) && app(Alcada::class)->config($businessId)['ativo'] ? null : 'A alçada de compras desta empresa está desligada: ligar não muda nada.',
            'validade_do_preparo' => DB::table('business')->where('id', $businessId)->value('enable_product_expiry') ? null : 'O controle de validade desta empresa está desligado: a data não será calculada.',
            'consumo_da_receita' => $this->regras->ligada($businessId, 'contagem_de_estoque') ? null : 'O relatório compara duas contagens: ligue também a contagem de estoque.',
            SeriesDaOs::REGRA => $this->regras->ligada($businessId, 'numero_de_serie') ? null : 'Ligue também o número de série: sem ele, ligar não muda nada.',
        ]);
    }

    /** Quem lançou há pouco algo com custo e não tem a permissão de ver preço de compra. @return list<string> */
    private function usamOCustoSemPermissao(int $businessId): array
    {
        $desde = now()->subDays(self::DIAS);
        $quem = DB::table('transactions')->where('business_id', $businessId)->where('created_at', '>=', $desde)
            // `opening_stock` sem produto é movimento interno (sobra, contagem), que não pede custo a ninguém.
            ->where(fn ($q) => $q->whereIn('type', ['sell_transfer', 'stock_adjustment', 'purchase', 'purchase_order', 'purchase_return'])->orWhere(fn ($i) => $i->where('type', 'opening_stock')->whereNotNull('opening_stock_product_id')))
            ->distinct()->pluck('created_by')
            ->merge(DB::table('compras_cotacoes')->where('business_id', $businessId)->where('created_at', '>=', $desde)->distinct()->pluck('created_by'))->unique();

        return $this->ativosSem($businessId, 'view_purchase_price', [], $quem->all());
    }

    /** @param  list<string>  $nomes */
    private static function nomes(array $nomes): string
    {
        return implode(', ', array_slice($nomes, 0, 5)).(count($nomes) > 5 ? ' e mais '.(count($nomes) - 5) : '');
    }

    /**
     * Pessoas ativas sem uma permissão, e com alguma das outras quando pedidas.
     *
     * @param  list<string>  $masCom
     * @param  array<int, mixed>|null  $entre
     * @return list<string>
     */
    private function ativosSem(int $businessId, string $permissao, array $masCom = [], ?array $entre = null): array
    {
        return array_values(User::query()->where('business_id', $businessId)->when($entre !== null, fn ($q) => $q->whereIn('id', $entre))->where('allow_login', 1)->where('status', 'active')->with(['roles.permissions', 'permissions'])->get()
            ->reject(fn (User $u) => $u->roles->contains('name', 'Admin#'.$businessId) || $u->getAllPermissions()->contains('name', $permissao)
                || ($masCom !== [] && $u->getAllPermissions()->whereIn('name', $masCom)->isEmpty()))
            ->map(fn (User $u): string => trim("{$u->first_name} {$u->last_name}") ?: (string) $u->username)->all());
    }
}
