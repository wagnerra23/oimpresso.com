<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use App\Utils\ModuleUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * O que a tela "Regras da loja" mostra: as chaves de `RegrasDaLoja` em grupos, com nome curto, o número que algumas
 * pedem, do que cada uma depende e quem mexeu. Quem grava é sempre `RegrasDaLoja::definir`, o mesmo do comando.
 *
 * Chave nova que ninguém pôs num grupo aparece em "Outras", com o texto dela: nada fica escondido.
 */
final class PainelDasRegras
{
    /** grupo => chave => nome curto */
    private const GRUPOS = [
        'Venda e caixa' => [
            'frente_de_caixa' => 'Frente de caixa',
            'condicional' => 'Condicional (provar em casa)', 'nota_da_condicional' => 'Nota da condicional',
            'consignacao_com_revendedora' => 'Consignação com revendedora', 'lista_da_vez' => 'Lista da vez', 'tabela_por_loja' => 'Tabela de preço por loja',
            'conferir_loja_ao_gravar' => 'Gravar só na loja da pessoa', 'desconto_do_item_no_limite' => 'Desconto do item no limite da vendedora',
            'pedido_por_grade' => 'Pedido pela grade e preço por quantidade', 'reserva_com_sinal' => 'Reservar com sinal',
            'ajuste_de_peca' => 'Ajuste e bainha', 'compra_da_funcionaria' => 'Compra da funcionária', 'venda_sem_internet' => 'Vender sem internet',
            'pix_confirmado_no_caixa' => 'Pix confirmado no caixa', 'autoatendimento' => 'Autoatendimento', 'resposta_sugerida' => 'Resposta sugerida (IA)',
        ],
        'Promoção e vales' => [
            'promocao_no_caixa' => 'Promoção no caixa', 'leve_pague' => 'Leve e pague', 'cupom' => 'Cupom de desconto',
            'vale_presente' => 'Vale-presente',
            'remarcacao_programada' => 'Remarcação programada',
        ],
        'Troca e devolução' => [
            'troca_pelo_valor_pago' => 'Troca pelo valor pago', 'cupom_de_presente' => 'Cupom de presente',
            'credito_vence_na_hora' => 'Crédito vence na hora', 'devolver_na_hora' => 'Devolver o dinheiro na hora',
            'troca_de_outra_loja' => 'Troca de outra loja', 'devolucao_pelo_correio' => 'Devolução pelo correio',
        ],
        'Crediário' => [
            'crediario' => 'Crediário e carnê', 'juros_no_crediario' => 'Multa e juros no atraso', 'crediario_multa_pct' => 'Multa do atraso',
            'crediario_juros_mes_pct' => 'Juros do atraso', 'bloqueio_por_atraso' => 'Bloquear quem está em atraso',
            'limite_de_credito' => 'Limite de crédito da ficha', 'link_de_pagamento' => 'Link para pagar a parcela',
        ],
        'Estoque' => [
            'contagem_de_estoque' => 'Contagem de estoque', 'alerta_por_tamanho' => 'Aviso de estoque por tamanho', 'minimo_maximo' => 'Mínimo e máximo',
            'remanejamento' => 'Remanejar entre lojas', 'transito_fora_do_saldo' => 'Peça em trânsito fora do saldo',
            'contagem_rotativa' => 'Contagem rotativa', 'reposicao_do_salao' => 'Repor o salão', 'aviso_de_tamanho' => 'Aviso de tamanho que acabou',
            'mais_vendidas_por_tamanho' => 'Mais vendidas e encalhadas', 'veste_diferente' => 'Peça que veste diferente',
            'inventario_rfid' => 'Inventário por RFID',
        ],
        'Compra e cadastro' => [
            'grade_cruzada' => 'Grade pronta de cor e tamanho', 'colecao' => 'Coleção e estação', 'parcelas_na_compra' => 'Compra em parcelas',
            'entrada_xml' => 'Entrada pelo XML da nota', 'markup_na_compra' => 'Preço sugerido na compra', 'pack_na_compra' => 'Pack de fábrica',
            'alcada_na_compra' => 'Alçada da compra', 'consignado_do_fornecedor' => 'Consignado do fornecedor',
            'distribuir_compra' => 'Dividir a compra entre as lojas', 'qualidade_no_recebimento' => 'Qualidade no recebimento',
            'orcamento_de_compra' => 'Orçamento de compra', 'previsao_de_compra' => 'Previsão de compra', 'tendencia_por_foto' => 'Tendência pelas fotos (IA)',
            'texto_da_peca_com_ia' => 'Texto da peça (IA)', 'peca_pela_foto' => 'Peça pela foto (IA)', 'compra_pela_foto' => 'Compra pela foto (IA)',
            'foto_da_peca' => 'Arrumar a foto da peça', 'faccao' => 'Confecção própria e facção',
        ],
        'Equipe e clientes' => [
            'metas_da_loja' => 'Metas do mês', 'comissao_desconta_devolucao' => 'Comissão e devolução a pagar',
            'aniversario_da_ficha_na_regua' => 'Aniversário da ficha nas mensagens',
            'campanhas_da_loja' => 'Campanhas e clientes para chamar', 'fidelidade_por_nivel' => 'Fidelidade por nível',
            'dados_do_cliente' => 'Dados pessoais do cliente', 'combina_com' => 'Combina com', 'tamanho_da_cliente' => 'Tamanho da cliente',
            'venda_dividida' => 'Venda dividida', 'fora_do_padrao' => 'Fora do padrão', 'resumo_da_loja' => 'Resumo da loja',
        ],
        'Rede e internet' => [
            'peca_vende_onde_chegou' => 'Vender onde a peça chegou',
            'receber_conferindo' => 'Receber transferência conferindo', 'transferencia_com_nota' => 'Transferência com nota',
            'acerto_entre_lojas' => 'Acerto entre lojas', 'caixa_por_loja' => 'Caixa por loja', 'peca_de_outra_loja' => 'Peça de outra loja',
            'fechamento_da_rede' => 'Fechamento de todas as lojas', 'grupos_de_lojas' => 'Grupos de lojas', 'franquia' => 'Franquias e royalties', 'comparar_lojas' => 'Comparar lojas',
            'pedido_online' => 'Pedido do WhatsApp e do catálogo', 'pedido_do_site_na_loja' => 'Pedido do site na loja',
            'estoque_de_seguranca' => 'Estoque de segurança na internet', 'saldo_no_mercado_livre' => 'Saldo no Mercado Livre',
            'repasse_do_marketplace' => 'Conferir repasse do marketplace', 'entradas_na_loja' => 'Entradas e conversão por hora',
        ],
    ];

    /** Regras que são um número. `obrigatorio` = sem número não liga. */
    private const NUMEROS = [
        'bloqueio_por_atraso' => ['rotulo' => 'Dias de atraso permitidos', 'sufixo' => 'dias', 'casas' => 0, 'maximo' => 365, 'obrigatorio' => true],
        'condicional' => ['rotulo' => 'Prazo sugerido', 'sufixo' => 'dias', 'casas' => 0, 'maximo' => 90, 'obrigatorio' => false],
        'crediario_multa_pct' => ['rotulo' => 'Multa', 'sufixo' => '%', 'casas' => 2, 'maximo' => 100, 'obrigatorio' => true],
        'crediario_juros_mes_pct' => ['rotulo' => 'Juros ao mês', 'sufixo' => '%', 'casas' => 2, 'maximo' => 100, 'obrigatorio' => true],
        'markup_na_compra' => ['rotulo' => 'Markup sobre o custo', 'sufixo' => '%', 'casas' => 2, 'maximo' => 1000, 'obrigatorio' => true],
        'qualidade_no_recebimento' => ['rotulo' => 'Tamanho da amostra', 'sufixo' => '%', 'casas' => 0, 'maximo' => 100, 'obrigatorio' => false],
        'reserva_com_sinal' => ['rotulo' => 'Prazo sugerido', 'sufixo' => 'dias', 'casas' => 0, 'maximo' => 90, 'obrigatorio' => false],
        'reposicao_do_salao' => ['rotulo' => 'Peças de cada tamanho no salão', 'sufixo' => 'peças', 'casas' => 0, 'maximo' => 99, 'obrigatorio' => false],
        'fidelidade_por_nivel' => ['rotulo' => 'Período do comprado', 'sufixo' => 'meses', 'casas' => 0, 'maximo' => 60, 'obrigatorio' => false],
    ];

    /** Só faz efeito com uma destas chaves ligada. */
    private const PRECISA_DE = [
        'inventario_rfid' => ['contagem_de_estoque'],
        'nota_da_condicional' => ['condicional'],
        'juros_no_crediario' => ['crediario_multa_pct', 'crediario_juros_mes_pct'],
        'crediario_multa_pct' => ['juros_no_crediario'],
        'crediario_juros_mes_pct' => ['juros_no_crediario'],
    ];

    /** Só faz efeito com este cadastro: tabela, condição, o que falta e onde fazer. */
    private const CADASTRO = [
        'promocao_no_caixa' => ['discounts', ['is_active' => 1], 'Cadastre a promoção em Descontos.', '/discount'],
        'leve_pague' => ['leve_pague_campanhas', ['ativa' => 1], 'Cadastre a campanha em Leve e pague e cupons.', '/descontos/loja'],
        'tabela_por_loja' => ['business_locations', [['selling_price_group_id', '>', 0]], 'Escolha a tabela de preço no cadastro de cada loja.', '/business-location'],
        'desconto_do_item_no_limite' => ['users', [['max_sales_discount_percent', '>', 0]], 'Defina o limite de desconto no cadastro das vendedoras.', '/users'],
        'alerta_por_tamanho' => ['products', [['alert_quantity', '>', 0]], 'Preencha a quantidade de alerta no cadastro das peças.', '/products'],
        'colecao' => ['products', [['colecao', '>', '']], 'Preencha a coleção no cadastro das peças.', '/products'],
        'minimo_maximo' => ['loja_minimo_maximo', [], 'Defina o mínimo e o máximo das peças.', '/loja/minimo-maximo'],
        'metas_da_loja' => ['loja_metas', [], 'Grave a meta de cada loja em Metas do mês.', '/loja/metas'],
        'pedido_por_grade' => ['loja_faixas_de_preco', [], 'A grade já funciona. Para o preço cair com a quantidade, cadastre as faixas.', '/loja/preco-por-quantidade'],
        'fidelidade_por_nivel' => ['loja_niveis', [], 'Cadastre os níveis.', '/loja/fidelidade'],
        'cupom' => ['sell_coupons', [], 'Cadastre o cupom em Leve e pague e cupons.', '/descontos/loja'],
        'pack_na_compra' => ['loja_packs', [], 'Cadastre o pack: quantas peças de cada tamanho vêm na caixa.', '/loja/packs'],
        'remarcacao_programada' => ['loja_remarcacao_faixas', [], 'Defina as faixas de dias, giro e desconto.', '/loja/remarcacao-programada'],
        'orcamento_de_compra' => ['loja_orcamentos', [], 'Grave a verba de cada coleção.', '/loja/orcamento'],
        'compra_da_funcionaria' => ['loja_funcionarias', [], 'Defina o desconto e o limite de cada funcionária.', '/loja/compra-da-funcionaria'],
        'autoatendimento' => ['loja_terminais', ['revogado_em' => null], 'Cadastre o terminal da loja.', '/loja/autoatendimento/painel'],
        'grupos_de_lojas' => ['loja_grupos', [], 'Crie o primeiro grupo de lojas.', '/loja/grupos'],
        'aniversario_da_ficha_na_regua' => ['whatsapp_reguas_relacionamento', ['ativo' => 1], 'Ligue a mensagem de aniversário na régua de relacionamento, em Atendimento, Canais.', '/atendimento/canais'],
        'franquia' => ['loja_franqueados', [], 'Cadastre o contrato de cada franqueado.', '/loja/franquias'],
        'pix_confirmado_no_caixa' => ['fin_contas_bancarias', self::CONTA_DE_COBRANCA, 'Ligue a conta de cobrança do banco.', '/settings/payment-gateways'],
        'link_de_pagamento' => ['fin_contas_bancarias', self::CONTA_DE_COBRANCA, 'Ligue a conta de cobrança do banco.', '/settings/payment-gateways'],
    ];

    private const CONTA_DE_COBRANCA = [['deleted_at', '=', null], ['payment_gateway_credential_id', '>', 0]];

    /** Telas que só existem com a regra ligada: antes disso o aviso vai sem o link, que daria 404. */
    private const SO_LIGADA = ['/loja/', '/descontos/loja'];

    /** Uma parte só funciona com este módulo no plano da empresa: módulo, o que falta sem ele (UC-VLOJ-755). */
    private const MODULO = [
        'faccao' => ['manufacturing_module', 'A ficha técnica, que diz quanto tecido vai em cada peça, fica no módulo Fabricação, que não está no plano. Sem ele, dá para pedir a costura, receber as peças e pagar a mão de obra, mas o tecido não sai do estoque.'],
        'metas_da_loja' => ['essentials_module', 'A meta por vendedora e a comissão por faixa ficam no módulo Essentials (RH), que não está no plano. Sem ele, vale a meta da loja e a comissão fixa do cadastro de cada vendedora.'],
    ];

    public function __construct(private readonly RegrasDaLoja $regras, private readonly OQueSeguraAChave $segura, private readonly PecaVendeOndeChegou $chegada) {}

    /** @return list<array{nome: string, regras: list<array<string, mixed>>}> */
    public function grupos(int $businessId): array
    {
        $gravadas = $this->regras->todas($businessId);
        $faltam = array_flip(array_keys(RegrasDaLoja::REGRAS));
        $saida = [];
        foreach (self::GRUPOS as $grupo => $regras) {
            $lista = [];
            foreach (array_intersect_key($regras, RegrasDaLoja::REGRAS) as $chave => $nome) {
                $lista[] = $this->regra($businessId, $chave, $nome, $gravadas);
                unset($faltam[$chave]);
            }
            $saida[] = ['nome' => $grupo, 'regras' => $lista];
        }
        if ($faltam !== []) {
            $saida[] = ['nome' => 'Outras', 'regras' => array_map(fn ($c) => $this->regra($businessId, $c, $this->nome($c), $gravadas), array_keys($faltam))];
        }

        return $saida;
    }

    /** Confere o número antes de gravar. Desligar só é recusado com trabalho aberto na função (UC-VLOJ-545). */
    public function definir(int $businessId, string $regra, bool $ligar, ?float $numero): void
    {
        $campo = self::numero($regra);
        if (! $ligar) {
            $this->gravar($businessId, $regra, null);

            return;
        }
        if ($campo === null) {
            $this->regras->definir($businessId, $regra, true);

            return;
        }
        if ($numero === null && $campo['obrigatorio']) {
            throw ValidationException::withMessages(['numero' => "Preencha \"{$campo['rotulo']}\" para ligar."]);
        }
        if ($numero !== null && ($numero <= 0 || $numero > $campo['maximo'] || round($numero, $campo['casas']) !== $numero)) {
            throw ValidationException::withMessages(['numero' => "{$campo['rotulo']}: use de ".($campo['casas'] > 0 ? '0,01' : '1')." a {$campo['maximo']}".($campo['casas'] > 0 ? ', com até 2 casas.' : ', sem casas.')]);
        }
        // Inteiro fica inteiro, como no comando.
        $this->regras->definir($businessId, $regra, match (true) {
            $numero === null => true,
            $numero === floor($numero) => (int) $numero,
            default => $numero,
        });
    }

    /** Volta a regra ao que era antes daquela mudança, se ninguém mexeu nela depois. */
    public function desfazer(int $businessId, int $mudancaId): void
    {
        $m = $this->mudancas($businessId)->where('id', $mudancaId)->first(['id', 'properties']);
        abort_if($m === null, 404);
        $p = (array) json_decode((string) $m->properties, true);
        $regra = (string) ($p['regra'] ?? '');
        abort_unless(array_key_exists($regra, RegrasDaLoja::REGRAS), 404);
        if ($this->regras->valor($businessId, $regra) !== ($p['depois'] ?? null)) {
            throw ValidationException::withMessages(['id' => 'Esta regra já mudou depois. Use o botão dela na lista.']);
        }
        $this->gravar($businessId, $regra, $p['antes'] ?? null);
    }

    private function gravar(int $businessId, string $regra, bool|int|float|null $valor): void
    {
        try {
            $this->regras->definir($businessId, $regra, $valor);
        } catch (LojaException $e) {
            throw ValidationException::withMessages(['regra' => $e->getMessage()]);
        }
    }

    /** @return list<array<string, mixed>> a mudança mais nova primeiro */
    public function historico(int $businessId, int $limite = 30): array
    {
        $atuais = $this->regras->todas($businessId);
        $linhas = $this->mudancas($businessId)->orderByDesc('id')->limit($limite)->get(['id', 'causer_id', 'properties', 'created_at']);
        // Quem mexeu pode ser o superadmin, que é de outra empresa: aqui sai só o nome.
        $pessoas = DB::table('users')->whereIn('id', $linhas->pluck('causer_id')->filter()->unique())
            ->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $vista = [];
        $saida = [];
        foreach ($linhas as $l) {
            $p = (array) json_decode((string) $l->properties, true);
            $regra = (string) ($p['regra'] ?? '');
            $ultima = ! isset($vista[$regra]);
            $vista[$regra] = true;
            $saida[] = [
                'id' => (int) $l->id, 'nome' => $this->nome($regra), 'quando' => Carbon::parse($l->created_at)->format('Y-m-d H:i'),
                'quem' => $l->causer_id === null ? 'Pelo computador' : (string) ($pessoas[(int) $l->causer_id] ?? 'Pessoa removida'),
                'antes' => $this->escrito($regra, $p['antes'] ?? null), 'depois' => $this->escrito($regra, $p['depois'] ?? null),
                'desfaz' => $ultima && array_key_exists($regra, RegrasDaLoja::REGRAS) && ($atuais[$regra] ?? null) === ($p['depois'] ?? null),
            ];
        }

        return $saida;
    }

    /** @param  array<string, mixed>  $gravadas */
    private function regra(int $businessId, string $chave, string $nome, array $gravadas): array
    {
        $valor = $gravadas[$chave] ?? null;

        return [
            'chave' => $chave, 'nome' => $nome, 'texto' => RegrasDaLoja::REGRAS[$chave], 'ligada' => (bool) $valor,
            'valor' => is_int($valor) || is_float($valor) ? $valor : null, 'numero' => self::numero($chave),
            'avisos' => $this->avisos($businessId, $chave, $gravadas), 'acao' => $valor ? $this->acao($businessId, $chave) : null,
        ];
    }

    /** Um passo que a própria regra oferece, feito só no clique (UC-VLOJ-752). @return array{texto: string, rotulo: string, url: string}|null */
    private function acao(int $businessId, string $chave): ?array
    {
        $n = $chave === PecaVendeOndeChegou::CHAVE ? $this->chegada->paradas($businessId) : 0;

        return $n === 0 ? null : ['texto' => $n === 1 ? '1 peça já tem saldo em uma loja e não aparece na venda de lá.' : "{$n} peças já têm saldo em lojas onde não aparecem na venda (cada loja conta uma vez).",
            'rotulo' => $n === 1 ? 'Mostrar esta peça na venda' : "Mostrar estas {$n} na venda", 'url' => '/loja/regras/ligar-pecas'];
    }

    /** O que falta para a regra fazer efeito, e o que saber antes de desligar. @return list<array{texto: string, url: ?string, rotulo?: string}> */
    private function avisos(int $businessId, string $chave, array $gravadas): array
    {
        $avisos = [];
        $precisa = array_values(array_intersect(self::PRECISA_DE[$chave] ?? [], array_keys(RegrasDaLoja::REGRAS)));
        if ($precisa !== [] && array_filter(array_intersect_key($gravadas, array_flip($precisa))) === []) {
            $avisos[] = ['texto' => 'Só vale com '.implode(' ou ', array_map(fn ($c) => '"'.$this->nome($c).'"', $precisa)).' ligada.', 'url' => null];
        }
        if (isset(self::MODULO[$chave]) && ! $this->noPlano($businessId, self::MODULO[$chave][0])) {
            $avisos[] = ['texto' => self::MODULO[$chave][1], 'url' => null];
        }
        if (($c = self::CADASTRO[$chave] ?? null) !== null) {
            [$tabela, $onde, $texto, $url] = $c;
            if (! DB::table($tabela)->where('business_id', $businessId)->where($onde)->exists()) {
                $avisos[] = empty($gravadas[$chave]) && Str::startsWith($url, self::SO_LIGADA) ? ['texto' => $texto, 'url' => null, 'rotulo' => 'Depois de ligar:'] : ['texto' => $texto, 'url' => $url];
            }
        }
        if ($chave === 'fidelidade_por_nivel' && ! DB::table('business')->where('id', $businessId)->where('enable_rp', 1)->exists()) {
            $avisos[] = ['texto' => 'Os pontos estão desligados: ligue em Configurações da empresa, Pontos.', 'url' => '/business/settings'];
        }
        if (! empty($gravadas[$chave]) && ($aviso = $this->segura->aviso($businessId, $chave)) !== null) {
            $avisos[] = ['texto' => $aviso, 'url' => null, 'rotulo' => 'Antes de desligar:'];
        }

        return $avisos;
    }

    /** O plano é o da empresa mostrada, e não o que a pessoa enxerga: o superadmin veria tudo como contratado. */
    private function noPlano(int $businessId, string $modulo): bool
    {
        if (! app(ModuleUtil::class)->isSuperadminInstalled()) {
            return true;
        }
        /** @var \Modules\Superadmin\Entities\Subscription|null $assinatura o docblock do dono diz Response */
        $assinatura = \Modules\Superadmin\Entities\Subscription::active_subscription($businessId);
        $detalhes = $assinatura?->package_details;

        return is_array($detalhes) && ! empty($detalhes[$modulo]);
    }

    private function nome(string $chave): string
    {
        foreach (self::GRUPOS as $regras) {
            if (isset($regras[$chave])) {
                return $regras[$chave];
            }
        }

        return Str::ucfirst(str_replace('_', ' ', $chave));
    }

    /** @return array{rotulo: string, sufixo: string, casas: int, maximo: int, obrigatorio: bool}|null */
    private static function numero(string $chave): ?array
    {
        return self::NUMEROS[$chave] ?? null;
    }

    private function escrito(string $chave, mixed $valor): string
    {
        if (! $valor) {
            return 'desligada';
        }
        if (is_int($valor) || is_float($valor)) {
            return rtrim(rtrim(number_format((float) $valor, 2, ',', '.'), '0'), ',').(($n = self::numero($chave)) === null ? '' : ($n['sufixo'] === '%' ? '%' : ' '.((float) $valor === 1.0 ? (['dias' => 'dia', 'peças' => 'peça', 'meses' => 'mês'][$n['sufixo']] ?? $n['sufixo']) : $n['sufixo'])));
        }

        return 'ligada';
    }

    private function mudancas(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('activity_log')->where('log_name', RegrasDaLoja::GRUPO)->where('subject_type', (new Business)->getMorphClass())
            ->where('subject_id', $businessId);
    }
}
