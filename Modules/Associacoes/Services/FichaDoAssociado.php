<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Associacoes\Entities\Associada;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\Fisio\Entities\Patient;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\LinhaCuidado\Services\DossieDoPaciente as DossieDaLinha;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;
use Throwable;

/**
 * Ficha única do associado (PR U1 · U1-06): uma pessoa, uma página.
 *
 * O associado é um contato do núcleo (ADR 0451 D3); o paciente da Saúde é o do Fisio, ligado ao
 * MESMO contato (ADR 0461 D2/0466). Esta classe só junta, pela porta de cada módulo dono, o que
 * cada aba mostra — nenhuma regra de acesso é reescrita aqui:
 *
 *  - Saúde e Documentos: o dossiê do LinhaCuidado ({@see DossieDaLinha::montar}), só com o
 *    módulo liberado para o usuário, o paciente no alcance dele ({@see DossieDaLinha::podeVer}) E
 *    o aceite `dossie_saude` do próprio associado (ADR 0451 D5). Sem um dos três, a aba diz qual
 *    falta e o servidor não manda dado clínico.
 *  - Direitos: pedidos do Direitos no alcance do usuário ({@see DireitosAcesso::planos}).
 *  - Jurídico: autorizações e casos do Juridico ({@see JuridicoAcesso}); só o advogado abre o caso.
 *
 * Módulo ausente ou desligado na empresa: a aba volta `liberado = false` com o motivo — a tela
 * explica e não quebra. Nada é lido de outra empresa: todos os Models usam o escopo de empresa.
 */
final class FichaDoAssociado
{
    public const SEM_MODULO = 'sem_modulo';

    public const SEM_PERMISSAO = 'sem_permissao';

    public const SEM_PACIENTE = 'sem_paciente';

    public const SEM_AUTORIZACAO = 'sem_autorizacao';

    /** Paciente da Saúde ligado ao contato do associado, ou null. */
    public function pacienteDe(int $contactId): ?int
    {
        if ($contactId <= 0 || ! class_exists(Patient::class)) {
            return null;
        }
        $id = Patient::query()->where('contact_id', $contactId)->whereNull('blocked_at')->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Pacientes por contato, numa consulta só (lista de associados).
     *
     * @param  list<int>  $contactIds
     * @return array<int, int> contact_id => paciente_id
     */
    public function pacientesDe(array $contactIds): array
    {
        if ($contactIds === [] || ! class_exists(Patient::class)) {
            return [];
        }

        return Patient::query()->whereIn('contact_id', array_values(array_unique($contactIds)))->whereNull('blocked_at')
            ->orderBy('id')->get(['id', 'contact_id'])
            ->reverse()
            ->mapWithKeys(static fn ($p) => [(int) $p->contact_id => (int) $p->id])
            ->all();
    }

    /** Associado da empresa ligado ao paciente (para Pacientes e Linha de cuidado abrirem a ficha). */
    public function associadoDoPaciente(int $businessId, int $pacienteId): ?int
    {
        if (! class_exists(Patient::class)) {
            return null;
        }
        $contato = Patient::query()->whereKey($pacienteId)->value('contact_id');
        if ($contato === null) {
            return null;
        }
        // business_id explícito além do HasBusinessScope (ADR 0093).
        $id = Associada::query()->where('business_id', $businessId)->where('contact_id', (int) $contato)->orderByDesc('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * As abas que dependem de outros módulos.
     *
     * @return array{paciente_id: int|null, saude: array<string, mixed>, direitos: array<string, mixed>, juridico: array<string, mixed>, documentos: array<string, mixed>}
     */
    public function abas(Associada $a, Authenticatable $user, int $businessId, bool $saudeAutorizada): array
    {
        $paciente = $this->pacienteDe((int) $a->contact_id);
        $dossie = $this->dossieDaLinha($paciente, $user, $businessId, $saudeAutorizada);

        return [
            'paciente_id' => $paciente,
            'saude' => $dossie['motivo'] === null
                ? ['liberado' => true, 'motivo' => null, 'plano' => $dossie['dados']['plano'] ?? null, 'agora' => $dossie['dados']['agora'] ?? [], 'href' => "/linha-cuidado/pacientes/{$paciente}"]
                : ['liberado' => false, 'motivo' => $dossie['motivo'], 'plano' => null, 'agora' => [], 'href' => null],
            'documentos' => $dossie['motivo'] === null
                ? ['liberado' => true, 'motivo' => null, 'itens' => array_slice((array) ($dossie['dados']['documentos'] ?? []), 0, 30), 'href' => "/fisio/pacientes/{$paciente}/documentos"]
                : ['liberado' => false, 'motivo' => $dossie['motivo'], 'itens' => [], 'href' => null],
            'direitos' => $this->direitos($paciente, $user, $businessId),
            'juridico' => $this->juridico($paciente, $user, $businessId),
        ];
    }

    /** @return array{motivo: string|null, dados: array<string, mixed>} */
    private function dossieDaLinha(?int $paciente, Authenticatable $user, int $biz, bool $autorizada): array
    {
        if (! class_exists(DossieDaLinha::class) || ! class_exists(LinhaCuidadoAcesso::class)) {
            return ['motivo' => self::SEM_MODULO, 'dados' => []];
        }
        if (! app(LinhaCuidadoAcesso::class)->liberado($user, $biz)) {
            return ['motivo' => self::SEM_PERMISSAO, 'dados' => []];
        }
        if ($paciente === null) {
            return ['motivo' => self::SEM_PACIENTE, 'dados' => []];
        }
        if (! $autorizada) {
            return ['motivo' => self::SEM_AUTORIZACAO, 'dados' => []];
        }
        $linha = app(DossieDaLinha::class);
        if (! $linha->podeVer($paciente, $user)) {
            return ['motivo' => self::SEM_PERMISSAO, 'dados' => []];
        }
        try {
            $ficha = app(PacientesDaLinha::class)->ficha($paciente);
            if ($ficha === null) {
                return ['motivo' => self::SEM_PACIENTE, 'dados' => []];
            }

            $plano = $linha->planoDoPaciente($paciente, $user);
            // Mesmo registro de acesso do dossiê do LinhaCuidado: abrir a ficha com saúde fica no log do plano.
            if ($plano !== null && class_exists(RegistroDeAcesso::class)) {
                app(RegistroDeAcesso::class)->registrar($plano, $user, 'dossie_visto', ['origem' => 'ficha_do_associado']);
            }

            return ['motivo' => null, 'dados' => $linha->montar($ficha, $plano, $user, $biz)];
        } catch (Throwable $e) {
            report($e);

            return ['motivo' => self::SEM_MODULO, 'dados' => []];
        }
    }

    /** @return array<string, mixed> */
    private function direitos(?int $paciente, Authenticatable $user, int $biz): array
    {
        if (! class_exists(DireitosAcesso::class) || ! class_exists(Pedido::class)) {
            return ['liberado' => false, 'motivo' => self::SEM_MODULO, 'pedidos' => []];
        }
        $acesso = app(DireitosAcesso::class);
        if (! $acesso->liberado($user, $biz)) {
            return ['liberado' => false, 'motivo' => self::SEM_PERMISSAO, 'pedidos' => []];
        }
        if ($paciente === null) {
            return ['liberado' => true, 'motivo' => self::SEM_PACIENTE, 'pedidos' => []];
        }
        $planos = $acesso->planos($user)->where('paciente_id', $paciente)->pluck('id')->map(static fn ($v) => (int) $v)->all();
        $pedidos = $planos === [] ? [] : Pedido::query()->where('business_id', $biz)->whereIn('plano_id', $planos)
            ->latest('id')->limit(20)->get()
            ->map(static fn (Pedido $p) => [
                'id' => (int) $p->id,
                'tipo' => Pedido::rotuloDoTipo((string) $p->tipo),
                'situacao' => (string) $p->situacao,
                'situacao_rotulo' => Pedido::rotuloDaSituacao((string) $p->situacao),
                'pericia_em' => $p->pericia_em?->toDateString(),
                'prazo_recurso_ate' => $p->prazo_recurso_ate?->toDateString(),
                'href' => "/meus-direitos/planos/{$p->plano_id}",
            ])->values()->all();

        return ['liberado' => true, 'motivo' => null, 'pedidos' => $pedidos, 'novo_href' => $planos === [] ? '/meus-direitos' : "/meus-direitos/planos/{$planos[0]}"];
    }

    /** @return array<string, mixed> */
    private function juridico(?int $paciente, Authenticatable $user, int $biz): array
    {
        if (! class_exists(JuridicoAcesso::class) || ! class_exists(Caso::class) || ! class_exists(Autorizacao::class)) {
            return ['liberado' => false, 'motivo' => self::SEM_MODULO, 'autorizacoes' => 0, 'casos' => []];
        }
        $acesso = app(JuridicoAcesso::class);
        if (! $acesso->liberado($user, $biz)) {
            return ['liberado' => false, 'motivo' => self::SEM_PERMISSAO, 'autorizacoes' => 0, 'casos' => []];
        }
        if ($paciente === null) {
            return ['liberado' => true, 'motivo' => self::SEM_PACIENTE, 'autorizacoes' => 0, 'casos' => []];
        }
        $advogado = $acesso->ehAdvogado($user);
        // business_id explícito além do HasBusinessScope (ADR 0093).
        $autorizacoes = Autorizacao::query()->where('business_id', $biz)->where('paciente_id', $paciente)->whereNull('revogada_em')->count();
        $casos = $advogado
            ? $acesso->casos($user)->where('paciente_id', $paciente)->latest('id')->limit(10)->get()
                ->map(static fn (Caso $c) => [
                    'id' => (int) $c->id,
                    'tipo' => (string) $c->tipo,
                    'situacao' => (string) (config('juridico.situacoes_caso')[$c->situacao] ?? $c->situacao),
                    'href' => "/juridico/casos/{$c->id}",
                ])->values()->all()
            : [];

        return [
            'liberado' => true,
            'motivo' => null,
            'advogado' => $advogado,
            'autorizacoes' => $autorizacoes,
            'casos' => $casos,
            'href' => $advogado ? '/juridico' : '/juridico/autorizacoes',
        ];
    }
}
