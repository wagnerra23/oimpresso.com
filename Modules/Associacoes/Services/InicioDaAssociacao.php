<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Início da associação (PR U1 · U1-02/U1-03): o que a diretoria precisa ver ao entrar.
 *
 * Cinco blocos — associados ativos, laudos por etapa, prazos de direitos da semana, pendências da
 * diretoria e próximos encontros — e o primeiro uso guiado em 4 passos. Cada número traz o
 * endereço da lista JÁ filtrada (`href`), para a diretoria ir direto ao que importa.
 *
 * Os passos marcam sozinhos: cada um é uma pergunta ao banco da própria empresa (nada guardado
 * à parte), então fazer a tarefa em qualquer tela já conta.
 *
 * Só a empresa da sessão (ADR 0093 · 0464): toda consulta filtra `business_id` e passa pelo alcance
 * de {@see AssociacoesAcesso}. Nenhum dado clínico: laudo aqui é só a ETAPA do pedido.
 */
final class InicioDaAssociacao
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly Consentimentos $consentimentos,
        private readonly PendenciaDiretoria $pendencia,
    ) {}

    /** A ficha da própria associação dentro da empresa (a primeira no alcance). */
    public function associacao(Authenticatable $user, int $biz): ?Associacao
    {
        /** @var Associacao|null $a */
        $a = $this->acesso->restringir(Associacao::query()->where('business_id', $biz), $user, 'id')->orderBy('id')->first();

        return $a;
    }

    /** @return array<string, mixed> */
    public function blocos(Authenticatable $user, int $biz): array
    {
        $associados = $this->acesso->restringir(Associada::query()->where('assoc_associadas.business_id', $biz), $user);
        $ativos = (clone $associados)->where('situacao', 'ativa')->pluck('id')->map(static fn ($v) => (int) $v)->all();
        $comAceite = $this->consentimentos->comVigente($biz, $ativos, Consentimentos::ASSOCIADA);

        return [
            'associados' => [
                'ativos' => count($ativos),
                'total' => (clone $associados)->count(),
                'aceite_pendente' => count(array_diff($ativos, $comAceite)),
                'href' => '/associacoes/associadas?situacao=ativa',
            ],
            'laudos' => $this->laudos($biz, $ativos),
            'prazos' => $this->prazos($user, $biz),
            'pendencias' => $this->pendencias($user, $biz, count(array_diff($ativos, $comAceite))),
            'encontros' => $this->encontros($biz),
        ];
    }

    /**
     * Primeiro uso guiado. Cada passo é `feito` quando o dado existe — ninguém marca à mão.
     *
     * @return list<array{chave: string, titulo: string, detalhe: string, feito: bool, href: string, acao: string}>
     */
    public function passos(Authenticatable $user, int $biz): array
    {
        $a = $this->associacao($user, $biz);
        $temDiretoria = $a !== null && is_array($a->diretoria) && $a->diretoria !== [];
        $temEstatuto = $a !== null && DocumentoAssociacao::query()->where('business_id', $biz)
            ->where('associacao_id', (int) $a->id)->where('tipo', 'estatuto')->whereNull('removido_em')->exists();
        $temAssociados = Associada::query()->where('business_id', $biz)->exists();
        // Profissional convidado = alguém da equipe além de quem abriu a conta (o dono) e de quem está usando.
        $dono = (int) DB::table('business')->where('id', $biz)->value('owner_id');
        $temEquipe = DB::table('users')->where('business_id', $biz)->whereNotIn('id', [$dono, (int) $user->getAuthIdentifier()])
            ->whereNull('deleted_at')->where('user_type', 'user')->exists();
        // Link do app entregue a alguma associada (o link antigo da área saiu em 2026-12-05).
        $temPortal = app(LinkDoAppDaAssociada::class)->algumEmitido($biz);

        return [
            [
                'chave' => 'diretoria',
                'titulo' => 'Diretoria e estatuto',
                'detalhe' => 'Quem faz parte da diretoria e o estatuto da associação.',
                'feito' => $temDiretoria && $temEstatuto,
                'href' => '/associacoes/documentos',
                'acao' => $temDiretoria ? 'Enviar o estatuto' : 'Cadastrar a diretoria',
            ],
            [
                'chave' => 'associados',
                'titulo' => 'Trazer os associados',
                'detalhe' => 'De uma planilha ou da lista do WhatsApp, em poucos minutos.',
                'feito' => $temAssociados,
                'href' => '/associacoes/associados/importar',
                'acao' => 'Importar associados',
            ],
            [
                'chave' => 'profissionais',
                'titulo' => 'Convidar profissionais',
                'detalhe' => 'Médicos, fisioterapeutas e quem mais atende os associados.',
                'feito' => $temEquipe,
                'href' => Route::has('linha-cuidado.profissionais') ? '/linha-cuidado/profissionais' : '/users/create',
                'acao' => 'Convidar profissional',
            ],
            [
                'chave' => 'portal',
                'titulo' => 'Enviar o link do portal',
                'detalhe' => 'Cada associado acompanha a carteirinha e os direitos pelo celular.',
                'feito' => $temPortal,
                'href' => '/associacoes/associadas?situacao=ativa',
                'acao' => 'Enviar o primeiro link',
            ],
        ];
    }

    /**
     * Laudos (pedido da carteirinha) por etapa, só dos ativos.
     *
     * @param  list<int>  $ativos
     * @return array<string, mixed>
     */
    private function laudos(int $biz, array $ativos): array
    {
        $porEtapa = array_count_values(app(PedidoDeCarteirinha::class)->etapas($biz, $ativos));
        $etapas = [];
        foreach (PedidoDeCarteirinha::ETAPAS as $n => $e) {
            $etapas[] = ['n' => $n, 'titulo' => $e['titulo'], 'total' => (int) ($porEtapa[$n] ?? 0), 'href' => "/associacoes/associadas?carteirinha={$n}"];
        }

        return [
            'em_andamento' => array_sum(array_map(static fn ($e) => $e['n'] < 6 ? $e['total'] : 0, $etapas)),
            'etapas' => $etapas,
            'href' => '/associacoes/associadas?carteirinha=andamento',
        ];
    }

    /**
     * Prazos de direitos dos próximos 7 dias: perícia marcada ou fim do prazo de recurso.
     *
     * @return array<string, mixed>
     */
    private function prazos(Authenticatable $user, int $biz): array
    {
        if (! class_exists(DireitosAcesso::class) || ! class_exists(Pedido::class)) {
            return ['liberado' => false, 'total' => 0, 'itens' => [], 'href' => null];
        }
        $acesso = app(DireitosAcesso::class);
        if (! $acesso->liberado($user, $biz)) {
            return ['liberado' => false, 'total' => 0, 'itens' => [], 'href' => null];
        }
        $itens = $this->prazosDaSemana($user, $biz);

        return ['liberado' => true, 'total' => count($itens), 'itens' => array_slice($itens, 0, 5), 'href' => '/associacoes/associadas?prazo=semana'];
    }

    /**
     * Pedidos com prazo na semana, já com o associado (quando o paciente é associado).
     *
     * @return list<array{quando: string, o_que: string, tipo: string, associado_id: int|null, nome: string|null, href: string}>
     */
    public function prazosDaSemana(Authenticatable $user, int $biz): array
    {
        if (! class_exists(DireitosAcesso::class) || ! class_exists(Pedido::class) || ! app(DireitosAcesso::class)->liberado($user, $biz)) {
            return [];
        }
        $hoje = Carbon::today();
        $fim = $hoje->copy()->addDays(7)->endOfDay();
        $planos = app(DireitosAcesso::class)->planos($user)->pluck('id')->map(static fn ($v) => (int) $v)->all();
        if ($planos === []) {
            return [];
        }
        $pedidos = Pedido::query()->where('business_id', $biz)->whereIn('plano_id', $planos)
            ->where(fn ($q) => $q->whereBetween('pericia_em', [$hoje, $fim])->orWhereBetween('prazo_recurso_ate', [$hoje->toDateString(), $fim->toDateString()]))
            ->orderBy('id')->limit(50)->get();

        $porPaciente = $this->associadosDosPacientes($biz, $pedidos->pluck('paciente_id')->map(static fn ($v) => (int) $v)->all());
        $itens = [];
        foreach ($pedidos as $p) {
            $pericia = $p->pericia_em !== null && $p->pericia_em->betweenIncluded($hoje, $fim);
            $quando = $pericia ? $p->pericia_em->toDateString() : (string) $p->prazo_recurso_ate?->toDateString();
            $assoc = $porPaciente[(int) $p->paciente_id] ?? null;
            $itens[] = [
                'quando' => $quando,
                'o_que' => $pericia ? 'Perícia' : 'Último dia para recorrer',
                'tipo' => Pedido::rotuloDoTipo((string) $p->tipo),
                'associado_id' => $assoc['id'] ?? null,
                'nome' => $assoc['nome'] ?? null,
                'href' => $assoc !== null ? "/associacoes/associados/{$assoc['id']}?aba=direitos" : "/meus-direitos/planos/{$p->plano_id}",
            ];
        }
        usort($itens, static fn ($x, $y) => strcmp($x['quando'], $y['quando']));

        return $itens;
    }

    /**
     * @param  list<int>  $pacientes
     * @return array<int, array{id: int, nome: string, contact_id: int}> paciente_id => associado
     */
    public function associadosDosPacientes(int $biz, array $pacientes): array
    {
        if ($pacientes === [] || ! class_exists(Paciente::class)) {
            return [];
        }
        $contatos = Paciente::query()->whereKey(array_values(array_unique($pacientes)))->pluck('contact_id', 'id');
        $associados = Associada::query()->where('assoc_associadas.business_id', $biz)
            ->whereIn('contact_id', $contatos->values()->all())->with('contato:id,name')->get()
            ->keyBy(static fn (Associada $a) => (int) $a->contact_id);
        $saida = [];
        foreach ($contatos as $paciente => $contato) {
            $a = $associados->get((int) $contato);
            if ($a !== null) {
                $saida[(int) $paciente] = ['id' => (int) $a->id, 'nome' => (string) $a->contato?->getAttribute('name'), 'contact_id' => (int) $contato];
            }
        }

        return $saida;
    }

    /** @return array<string, mixed> */
    private function pendencias(Authenticatable $user, int $biz, int $aceitePendente): array
    {
        $itens = [];
        $a = $this->associacao($user, $biz);
        if ($a !== null) {
            $diretoria = $this->pendencia->situacao($a);
            if ($diretoria['estado'] !== PendenciaDiretoria::EM_DIA) {
                $itens[] = [
                    'chave' => 'ata',
                    'titulo' => $diretoria['estado'] === PendenciaDiretoria::ATRASADA ? 'Ata da nova diretoria atrasada' : 'Enviar a ata da nova diretoria',
                    'detalhe' => $diretoria['vence_em'] ? 'Prazo: '.Carbon::parse($diretoria['vence_em'])->format('d/m/Y') : '',
                    'tom' => $diretoria['estado'] === PendenciaDiretoria::ATRASADA ? 'danger' : 'warning',
                    'href' => '/associacoes/documentos',
                ];
            }
            $vencidos = DocumentoAssociacao::query()->where('business_id', $biz)->where('associacao_id', (int) $a->id)
                ->whereNull('removido_em')->whereNotNull('validade')->whereDate('validade', '<', Carbon::today())->count();
            if ($vencidos > 0) {
                $itens[] = [
                    'chave' => 'documentos',
                    'titulo' => $vencidos === 1 ? '1 documento da associação vencido' : "{$vencidos} documentos da associação vencidos",
                    'detalhe' => 'Envie a versão nova para manter a associação em dia.',
                    'tom' => 'warning',
                    'href' => '/associacoes/documentos',
                ];
            }
        }
        if ($aceitePendente > 0) {
            $itens[] = [
                'chave' => 'aceite',
                'titulo' => $aceitePendente === 1 ? '1 associado ainda não deu o aceite' : "{$aceitePendente} associados ainda não deram o aceite",
                'detalhe' => 'Mande o link do portal: o aceite é feito pelo celular.',
                'tom' => 'info',
                'href' => '/associacoes/associadas?aceite=pendente',
            ];
        }
        $itens = array_merge($itens, app(AvisosDaGestao::class)->itens($user, $biz));

        return ['total' => count($itens), 'itens' => $itens];
    }

    /** @return array<string, mixed> */
    private function encontros(int $biz): array
    {
        if (! class_exists(Assembleia::class) || ! Schema::hasTable('assoc_assembleias')) {
            return ['total' => 0, 'itens' => [], 'href' => '/associacoes/assembleias'];
        }
        $proximos = Assembleia::query()->where('business_id', $biz)->where('situacao', 'convocada')
            ->where('data', '>=', Carbon::today())->orderBy('data')->limit(3)->get();

        return [
            'total' => Assembleia::query()->where('business_id', $biz)->where('situacao', 'convocada')->where('data', '>=', Carbon::today())->count(),
            'itens' => $proximos->map(static fn (Assembleia $x) => [
                'id' => (int) $x->id,
                'titulo' => $x->tipo === 'extraordinaria' ? 'Assembleia extraordinária' : 'Assembleia ordinária',
                'quando' => $x->data->format('Y-m-d\TH:i'),
                'local' => (string) $x->local,
                'href' => '/associacoes/assembleias?ver='.$x->id,
            ])->values()->all(),
            'href' => '/associacoes/assembleias',
        ];
    }
}
