<?php

namespace Modules\Psicologia\Http\Controllers;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Psicologia\Entities\Acesso;
use Modules\Psicologia\Entities\Autorizacao;
use Modules\Psicologia\Entities\Escala;
use Modules\Psicologia\Entities\Documento;
use Modules\Psicologia\Entities\Evolucao;
use Modules\Psicologia\Entities\Psicologo;
use Modules\Psicologia\Entities\Registro;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\LinhaCuidado\Services\Assinatura\AssinaturaDeDocumento;
use Modules\Psicologia\Services\DocumentoPsicologicoAssinavel;
use Modules\Psicologia\Services\PacientesDoPsicologo;
use Modules\Psicologia\Services\PsicologiaAcesso;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Prontuário psicológico do paciente (US-PSI-001/002/003 · PT-03). Duas colunas que nunca se
 * misturam: o registro privado (só o que {@see PsicologiaAcesso::registrosVisiveis} devolve) e a
 * evolução publicada para a equipe. Abrir grava `prontuario_visto` com os ids exibidos.
 */
class PacienteController extends Controller
{
    use CasoDoPsicologo;

    public function __construct(
        private readonly PsicologiaAcesso $acesso,
        private readonly PacientesDoPsicologo $pacientes,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function show(Request $request, int $id): Response
    {
        [$psi, $plano] = $this->caso($request, $id);
        $pacienteId = (int) $plano->paciente_id;
        $registros = $this->acesso->registrosVisiveis($psi, $pacienteId)->with('autor.usuario:id,first_name,last_name')
            ->orderByDesc('atendido_em')->orderByDesc('id')->get();
        $this->log->registrar($plano->business_id, $request->user(), 'prontuario_visto', $pacienteId, [
            'plano_id' => $plano->id,
            'registros' => $registros->pluck('id')->map(static fn ($v) => (int) $v)->all(),
        ]);
        $retificados = $registros->pluck('retifica_id')->filter()->all();

        return Inertia::render('Psicologia/Paciente', [
            'caso' => [
                'plano_id' => (int) $plano->id,
                'paciente' => $this->pacientes->nome($pacienteId),
                'titulo' => $plano->titulo,
                'situacao' => $plano->situacao,
                'inicio' => $plano->inicio->toDateString(),
            ],
            'eu' => ['id' => (int) $psi->id, 'nome' => $psi->nome(), 'inscricao' => $psi->inscricao()],
            'tipos' => (array) config('psicologia.tipos_registro'),
            'evolucao_max' => (int) config('psicologia.evolucao_max', 600),
            'registros' => $registros->map(fn (Registro $r) => [
                'id' => (int) $r->id,
                'tipo' => $r->tipo,
                'atendido_em' => $r->atendido_em->toDateString(),
                'conteudo' => $r->conteudo,
                'autor' => $r->autor->nome(),
                'inscricao' => $r->autor->inscricao(),
                'meu' => $r->autor_id === $psi->id,
                'retifica_id' => $r->retifica_id,
                'retificado' => in_array($r->id, $retificados, true),
                'guardar_ate' => $r->guardar_ate->toDateString(),
                'gravado_em' => $r->created_at->toIso8601String(),
            ])->values()->all(),
            'evolucoes' => Evolucao::publicadasDoPlano((int) $plano->id)->all(),
            'autorizacoes' => Autorizacao::query()->with('psicologo.usuario:id,first_name,last_name')->vigentes()
                ->where('autor_id', $psi->id)->where('paciente_id', $pacienteId)->latest('id')->get()
                ->map(static fn (Autorizacao $a) => [
                    'id' => (int) $a->id,
                    'psicologo' => $a->psicologo->nome(),
                    'inscricao' => $a->psicologo->inscricao(),
                    'concedida_em' => $a->concedida_em->toIso8601String(),
                ])->values()->all(),
            'psicologos' => Psicologo::query()->with('usuario:id,first_name,last_name')->where('ativo', true)->whereKeyNot($psi->id)
                ->orderBy('id')->get()->map(static fn (Psicologo $p) => ['id' => (int) $p->id, 'nome' => $p->nome().' · '.$p->inscricao()])
                ->values()->all(),
            'escalas_disponiveis' => array_map(static fn (array $e) => ['nome' => $e['nome'], 'itens' => $e['itens'], 'max_item' => $e['max_item']], Escala::disponiveis()),
            // Gráfico por escala (autor + autorizados). O alerta só sai para o autor (US-PSI-004).
            'escalas' => $this->acesso->escalasVisiveis($psi, $pacienteId)->orderBy('aplicada_em')->orderBy('id')->get()
                ->map(static fn (Escala $e) => [
                    'id' => (int) $e->id,
                    'escala' => $e->escala,
                    'aplicada_em' => $e->aplicada_em->toDateString(),
                    'escore' => (int) $e->escore,
                    'alerta' => $e->alerta && $e->autor_id === $psi->id,
                ])->values()->all(),
            'tipos_documento' => (array) config('psicologia.tipos_documento'),
            'documentos' => $this->documentos($psi->id, $pacienteId, (int) $plano->business_id),
            'permissoes' => ['escrever' => $this->acesso->podeEscrever($plano, $request->user())],
            'historico' => $this->historico($plano->business_id, $pacienteId),
        ]);
    }

    /**
     * Documentos da Res. CFP 06/2019 do AUTOR (US-PSI-005), com a situação da assinatura ICP-Brasil.
     *
     * @return list<array<string, mixed>>
     */
    private function documentos(int $autorId, int $pacienteId, int $biz): array
    {
        $docs = Documento::query()->where('business_id', $biz)->where('autor_id', $autorId)->where('paciente_id', $pacienteId)
            ->orderByDesc('emitido_em')->orderByDesc('id')->get();
        $assinavel = app(DocumentoPsicologicoAssinavel::class);
        $hashes = $docs->mapWithKeys(fn (Documento $d) => [(int) $d->id => $assinavel->documentoDe($d)->hash()])->all();
        $assinaturas = app(AssinaturaDeDocumento::class)->ultimas(DocumentoPsicologicoAssinavel::ALVO, array_keys($hashes), $biz, $hashes);

        return $docs->map(static fn (Documento $d) => ['id' => (int) $d->id, 'tipo' => $d->tipo, 'emitido_em' => $d->emitido_em->toDateString()]
            + $d->corpo() + ['assinatura' => $assinaturas[$d->id] ?? ['situacao' => 'sem_assinatura', 'versao' => null]])->values()->all();
    }

    /**
     * Últimos 30 acessos ao prontuário deste paciente (quem, o quê, quando) — sem conteúdo.
     *
     * @return list<array{id: int, acao: string, quem: string, quando: string}>
     */
    private function historico(int $biz, int $pacienteId): array
    {
        $acessos = Acesso::query()->where('business_id', $biz)->where('paciente_id', $pacienteId)->latest('id')->limit(30)->get();
        $nomes = User::query()->whereIn('id', $acessos->pluck('user_id')->filter()->unique()->values()->all())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(static fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();

        return $acessos->map(static fn (Acesso $a) => [
            'id' => (int) $a->id,
            'acao' => $a->acao,
            'quem' => $a->user_id === null ? 'sistema' : ($nomes[$a->user_id] ?? 'Usuário #'.$a->user_id),
            'quando' => $a->created_at->toIso8601String(),
        ])->values()->all();
    }
}