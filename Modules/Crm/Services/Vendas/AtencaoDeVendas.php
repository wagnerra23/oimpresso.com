<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O que pede atenção hoje (US-CRM-108): negócio parado, sem próxima tarefa, tarefa vencida, proposta a vencer,
 * com a próxima ação sugerida e a mensagem pronta. Sai de regra e dos dados da empresa, sem IA e sem enviar nada.
 */
final class AtencaoDeVendas
{
    private const MENSAGENS = [
        'lead' => 'Oi, {nome}! Vi o seu contato sobre {titulo}. Qual é o melhor horário para a gente conversar?',
        'qualificacao' => 'Oi, {nome}! Para eu montar algo do seu tamanho, me conta: quantas pessoas vão usar e o que vocês usam hoje?',
        'proposta' => 'Oi, {nome}! Conseguiu olhar a proposta de {titulo}? Posso tirar qualquer dúvida.',
        'negociacao' => 'Oi, {nome}! O que falta para a gente começar {titulo}?',
    ];

    /** Com proposta aceita e o negócio ainda aberto, perguntar se o cliente viu a proposta soa como descuido. */
    private const ACEITOU = 'Oi, {nome}! Que bom que a proposta deu certo. Qual é o melhor dia para a gente começar?';

    public function __construct(
        private readonly FunilDaEmpresa $funil,
        private readonly TarefasDoNegocio $tarefas,
        private readonly OfertaService $ofertas,
        private readonly AjustesDeVendas $ajustes,
        private readonly RecursosDeVendas $recursos,
    ) {}

    /** @param list<int>|null $donos */
    public function hoje(int $businessId, ?array $donos): array
    {
        return [
            'tarefas' => $this->tarefas->pendentes($businessId, $donos, now()->endOfDay()),
            'parados' => $this->parados($businessId, $donos),
            'propostas' => $this->recursos->ligado($businessId, 'proposta_com_itens') ? $this->ofertas->paraRetorno($businessId, $donos) : [],
        ];
    }

    /**
     * Parado além do prazo da etapa, ou aberto sem próxima tarefa.
     *
     * @return list<array<string, mixed>>
     */
    public function parados(int $businessId, ?array $donos): array
    {
        $saida = [];
        foreach ($this->funil->funis($businessId) as $f) {
            foreach ($f['etapas'] as $e) {
                if ($e['terminal']) {
                    continue;
                }
                $limite = $e['prazo_dias'] > 0 ? now()->subDays($e['prazo_dias']) : null;
                $l = $this->funil->negocios($businessId, $f['id'], $donos)->where('stage', $e['id'])
                    ->select(['id', 'titulo', 'contact_id', 'owner_user_id', 'valor_estimado', 'etapa_desde', 'created_at'])
                    ->selectSub(DB::table('crm_negocio_tarefas as t')->whereColumn('t.deal_id', 'crm_deals.id')->whereNull('t.feita_em')->selectRaw('COUNT(*)'), 'com_tarefa')
                    ->selectSub(DB::table('crm_ofertas as o')->whereColumn('o.deal_id', 'crm_deals.id')->where('o.situacao', 'aceita')->selectRaw('COUNT(*)'), 'aceitas')
                    ->havingRaw('com_tarefa = 0'.($limite !== null ? ' OR COALESCE(etapa_desde, created_at) < ?' : ''), $limite !== null ? [$limite->toDateTimeString()] : [])
                    ->orderByRaw('COALESCE(etapa_desde, created_at)')->limit(100)->get();
                foreach ($l as $d) {
                    $dias = (int) Carbon::parse($d->etapa_desde ?? $d->created_at)->diffInDays(now(), true);
                    $saida[] = ['id' => (int) $d->id, 'titulo' => (string) $d->titulo, 'etapa' => $e['rotulo'], 'dias' => $dias, 'valor' => (float) $d->valor_estimado, 'sem_tarefa' => (int) $d->com_tarefa === 0,
                        'parado' => $e['prazo_dias'] > 0 && $dias >= $e['prazo_dias'], 'sugestao' => $this->sugerir($e['id'], $dias, (int) $d->com_tarefa === 0, (int) $d->aceitas > 0)];
                }
            }
        }
        usort($saida, fn ($a, $b) => [$b['parado'], $b['valor']] <=> [$a['parado'], $a['valor']]);

        return $saida;
    }

    /** Mensagem de retorno da etapa, para o vendedor revisar e mandar. */
    public function mensagem(int $businessId, object $deal): string
    {
        $propria = (array) $this->ajustes->ler($businessId, 'mensagens')['por_etapa'];
        $aceitou = in_array($deal->stage, ['proposta', 'negociacao'], true) && PropostasAceitas::do($businessId, (int) $deal->id) !== null;
        $modelo = $aceitou ? self::ACEITOU : (string) (($propria[$deal->stage] ?? '') ?: (self::MENSAGENS[$deal->stage] ?? 'Oi, {nome}! Está tudo certo por aí?'));
        $primeiro = ComoChamar::primeiroNome($businessId, (int) $deal->id, $deal->contact_id !== null ? (int) $deal->contact_id : null);

        return trim(str_replace(['Oi, {nome}!', '{nome}', '{titulo}'], [$primeiro !== '' ? "Oi, {$primeiro}!" : 'Oi!', $primeiro, (string) $deal->titulo], $modelo));
    }

    /**
     * Nota do contato, de 0 a 100, pelo perfil e pelo interesse, com o porquê.
     *
     * @return array{nota: int, motivos: list<string>}
     */
    public function nota(int $businessId, object $deal): array
    {
        $q = (array) json_decode((string) ($deal->qualificacao ?? ''), true);
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $deal->contact_id)->first(['email', 'mobile', 'tax_number']);
        $o = DB::table('crm_ofertas')->where('business_id', $businessId)->where('deal_id', $deal->id)->selectRaw('COALESCE(MAX(aberturas), 0) as abriu')->value('abriu');
        $sinais = [
            [20, 'Tem telefone e e-mail', $c !== null && strlen((string) preg_replace('/\D/', '', (string) $c->mobile)) >= 10 && ! empty($c->email)],
            [10, 'Empresa com CNPJ', $c !== null && strlen((string) preg_replace('/\D/', '', (string) $c->tax_number)) === 14],
            [10, 'Disse o ramo e o porte', ! empty($q['ramo']) && ! empty($q['porte'])],
            [20, 'Quer resolver logo', in_array($q['urgencia'] ?? '', ['agora', 'este_mes'], true)],
            [10, 'Veio por indicação', $deal->indicado_por_id !== null],
            [10, 'Já conversou com a equipe', $deal->primeiro_retorno_em !== null],
            [20, 'Abriu a proposta', (int) $o > 0],
        ];
        $tem = array_filter($sinais, fn ($s) => $s[2]);

        return ['nota' => array_sum(array_column($tem, 0)), 'motivos' => array_column($tem, 1)];
    }

    private function sugerir(string $etapa, int $dias, bool $semTarefa, bool $aceitou): string
    {
        return match (true) {
            $aceitou => 'Proposta aceita: combinar o começo e marcar como ganho',
            $etapa === 'lead' => 'Fazer o primeiro contato',
            $etapa === 'qualificacao' => 'Marcar a demonstração',
            $etapa === 'proposta' => $dias >= 7 ? 'Ligar e perguntar o que falta para decidir' : 'Confirmar se a proposta chegou',
            $etapa === 'negociacao' => 'Combinar a data de começar',
            default => $semTarefa ? 'Marcar a próxima conversa' : 'Retomar a conversa',
        };
    }
}
