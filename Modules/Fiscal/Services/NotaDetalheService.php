<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use App\Contact;
use App\Contracts\Financeiro\CobrancaDasVendas;
use App\Transaction;
use App\User;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use Modules\Fiscal\Http\Controllers\EventosController;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Spatie\Activitylog\Models\Activity;

/**
 * Itens, Eventos SEFAZ e Auditoria da gaveta da nota (UC-FNFE-88), as três seções do
 * `FxNotaDrawer` do protótipo (fiscal-page.jsx) que a gaveta de produção não tinha, e a
 * Cobrança da venda da nota (UC-FNFE-97).
 *
 * Só leitura. Recebe a nota JÁ resolvida pelo escopo da empresa (HasBusinessScope + `where`
 * explícito no controller): eventos e auditoria são filtrados por ela, não por id solto.
 */
class NotaDetalheService
{
    /** @var NfeService */
    private $nfeService;

    public function __construct(NfeService $nfeService)
    {
        $this->nfeService = $nfeService;
    }

    /**
     * @return array{itens: list<array<string,mixed>>, itensOrigem: string|null, eventos: list<array<string,mixed>>, auditoria: list<array<string,string>>, cliente: array<string,mixed>|null, cobranca: array<string,mixed>|null, guias: list<array<string,mixed>>}
     */
    public function detalhe(NfeEmissao $nota): array
    {
        [$itens, $origem] = $this->itens($nota);

        return [
            'itens'       => $itens,
            'itensOrigem' => $origem,
            'eventos'     => $this->eventos($nota),
            'auditoria'   => $this->auditoria($nota),
            'cliente'     => $this->cliente($nota),
            'cobranca'    => $this->cobranca($nota),
            'guias'       => $this->guias($nota),
        ];
    }

    /** Imposto que a nota deve a outro estado, com a função ligada. @return list<array<string,mixed>> */
    protected function guias(NfeEmissao $nota): array
    {
        if (! FuncoesDoFiscal::ligada((int) $nota->business_id, 'gnre')) {
            return [];
        }

        return array_map(fn (array $g): array => ['nome' => "{$g['nome']} de {$g['uf']}", 'valor' => ($g['centavos'] + $g['fundo']) / 100, 'vencimento' => date('d/m/Y', (int) strtotime($g['vencimento'])),
            'href' => $g['no_portal'] ? "/fiscal/nfe/{$nota->id}/gnre" : null], app(GuiaDeOutroEstado::class)->daNota($nota));
    }

    /**
     * Itens do XML da nota quando ele existe (é o documento fiscal); senão, as linhas da venda
     * pelo mesmo caminho e a mesma conta do emissor (`linhasDaNota` + vProd = round(q × vUn, 2),
     * `NfeService::montarItensNfe`), pulando a linha de valor zero como ele pula.
     *
     * @return array{0: list<array<string,mixed>>, 1: string|null}
     */
    protected function itens(NfeEmissao $nota): array
    {
        $xml = ArquivoFiscal::ler($nota->xml_path);
        if ($xml !== null && $xml !== '') {
            $doXml = $this->itensDoXml($xml);
            if ($doXml !== []) {
                return [$doXml, 'xml'];
            }
        }

        if (! $nota->transaction_id) {
            return [[], null];
        }

        $venda = Transaction::query()->where('business_id', $nota->business_id)->where('id', $nota->transaction_id)->first();
        $itens = [];
        foreach ($venda === null ? [] : $this->nfeService->linhasDaNota($venda, (array) (((array) ($nota->metadata ?? []))['kits'] ?? [])) as $l) {
            $qtd = (float) $l['quantidade'];
            $cent = (int) round($qtd * round((float) $l['valor_unitario'], 10) * 100);
            if ($qtd <= 0 || $cent <= 0) {
                continue;
            }
            $itens[] = [
                'nome' => $l['xprod'], 'codigo' => $l['cprod'], 'qtd' => $qtd, 'unidade' => $l['unidade'], 'valor' => $cent / 100,
                // O produto do cadastro: é nele que se corrige o NCM recusado (UC-FNFE-95).
                'produtoId' => (int) $l['product_id'],
            ];
        }

        return [$itens, $itens === [] ? null : 'venda'];
    }

    /** @return list<array<string,mixed>> */
    protected function itensDoXml(string $xml): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml, LIBXML_NONET)) {
            return [];
        }

        $itens = [];
        foreach ($dom->getElementsByTagName('det') as $det) {
            $prod = null;
            foreach ($det->childNodes as $n) {
                if ($n instanceof DOMElement && $n->localName === 'prod') {
                    $prod = $n;
                }
            }
            if ($prod === null) {
                continue;
            }
            $texto = function (string $tag) use ($prod): string {
                $no = $prod->getElementsByTagName($tag)->item(0);

                return $no === null ? '' : trim((string) $no->textContent);
            };
            $itens[] = [
                'nome'    => $texto('xProd'),
                'codigo'  => $texto('cProd'),
                'qtd'     => (float) $texto('qCom'),
                'unidade' => $texto('uCom') ?: 'UN',
                'valor'   => (float) $texto('vProd'),
            ];
        }

        return $itens;
    }

    /**
     * O cliente da venda, só quando a SEFAZ não aceitou a nota (UC-FNFE-95): é o que a sugestão
     * da Jana usa para abrir o cadastro e montar o aviso ao cliente. Nota aceita não precisa, e
     * não carregamos contato à toa. Telefone e e-mail só vêm se o cliente não recusou o canal
     * (LGPD, os mesmos `canReceive*Notification` dos outros avisos). Empresa explícita nas duas
     * tabelas (ADR 0093).
     *
     * @return array{id: int, nome: string, telefone: string|null, email: string|null}|null
     */
    protected function cliente(NfeEmissao $nota): ?array
    {
        if (! $nota->transaction_id || ! in_array($nota->status, NfeCockpitController::STATUS_REQUER_ACAO, true)) {
            return null;
        }

        $contatoId = DB::table('transactions')
            ->where('business_id', $nota->business_id)
            ->where('id', $nota->transaction_id)
            ->value('contact_id');
        if (! $contatoId) {
            return null;
        }

        $c = Contact::query()->where('business_id', $nota->business_id)->whereKey($contatoId)->first();
        if ($c === null) {
            return null;
        }

        return [
            'id'       => (int) $c->id,
            'nome'     => trim((string) ($c->supplier_business_name ?: $c->name)),
            'telefone' => $c->canReceiveWhatsappNotification() && trim((string) $c->mobile) !== '' ? trim((string) $c->mobile) : null,
            'email'    => $c->canReceiveEmailNotification() && trim((string) $c->email) !== '' ? trim((string) $c->email) : null,
        ];
    }

    /**
     * UC-FNFE-97 · a cobrança da venda da nota, pelo mesmo contrato que a folha da OS usa
     * (`CobrancaDasVendas`): só leitura, com a empresa da nota na consulta. Quem não vê contas a
     * receber recebe "restrita", sem número nem valor. Sem o Financeiro, vale o contrato nulo
     * ("sem_titulo"). Nota sem venda não tem cobrança a mostrar.
     *
     * @return array<string,mixed>|null
     */
    protected function cobranca(NfeEmissao $nota): ?array
    {
        if (! $nota->transaction_id) {
            return null;
        }

        return app(CobrancaDasVendas::class)->das(auth()->user(), (int) $nota->business_id, [(int) $nota->transaction_id]);
    }

    /**
     * Mesmos rótulos e as mesmas regras da tela Eventos (`EventosController`): justificativa
     * cortada em 200 caracteres (o texto da SEFAZ pode trazer PII do XML) e sem autor, porque
     * `nfe_eventos` não grava quem fez e o `activity_log` do evento seria de job ou webhook.
     *
     * @return list<array<string,mixed>>
     */
    protected function eventos(NfeEmissao $nota): array
    {
        return NfeEvento::query()
            ->where('business_id', $nota->business_id)
            ->where('emissao_id', $nota->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (NfeEvento $e) => [
                'id'        => $e->id,
                'tipo'      => EventosController::TIPOS[$e->tipo]['label'] ?? "Tipo {$e->tipo}",
                'sequencia' => data_get($e->payload_json, 'n_seq_evento'),
                'descricao' => mb_substr((string) ($e->justificativa ?? ''), 0, 200),
                'status'    => (string) $e->status,
                'cstat'     => $e->cstat_evento !== null ? (int) $e->cstat_evento : null,
                'quando'    => $e->created_at->format('d/m H:i'), // NOT NULL em nfe_eventos
            ])
            ->values()
            ->all();
    }

    /**
     * A trilha do `activity_log` da própria nota (LogsActivity do NfeEmissao: status, cstat,
     * número, chave e data). O `motivo` não aparece: o texto da SEFAZ pode trazer PII.
     * Sem usuário = a mudança veio de job ou webhook, e a tela diz "Sistema".
     *
     * @return list<array<string,string>>
     */
    protected function auditoria(NfeEmissao $nota): array
    {
        $atividades = Activity::query()
            ->where('subject_type', $nota->getMorphClass())
            ->where('subject_id', $nota->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $nomes = User::query()
            ->whereIn('id', $atividades->where('causer_type', (new User())->getMorphClass())->pluck('causer_id')->filter()->unique())
            ->where('business_id', $nota->business_id)
            ->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [$u->id => $u->nome_exibicao]);

        return $atividades->map(fn (Activity $a) => [
            'quando' => $a->created_at ? $a->created_at->format('d/m H:i') : '',
            'autor'  => $a->causer_id ? ($nomes[$a->causer_id] ?? 'Usuário') : 'Sistema',
            'acao'   => $this->descreverAtividade($a),
        ])->values()->all();
    }

    protected function descreverAtividade(Activity $a): string
    {
        $novo = (array) data_get($a->properties, 'attributes', []);
        $antigo = (array) data_get($a->properties, 'old', []);

        if ($a->event === 'created') {
            return 'registrou a nota'.(isset($novo['status']) ? " ({$novo['status']})" : '');
        }
        if (array_key_exists('status', $novo)) {
            $de = $antigo['status'] ?? null;
            $cstat = isset($novo['cstat']) ? " · cstat {$novo['cstat']}" : '';

            return 'situação '.($de ? "{$de} → " : '')."{$novo['status']}{$cstat}";
        }

        $campos = array_diff(array_keys($novo), ['motivo']);

        return $campos === [] ? (string) ($a->event ?: $a->description) : 'alterou '.implode(', ', $campos);
    }
}
