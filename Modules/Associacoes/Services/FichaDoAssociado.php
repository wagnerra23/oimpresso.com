<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Associacoes\Entities\Associada;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\LinhaCuidado\Services\DossieDoPaciente as DossieDaLinha;

/**
 * Ficha única do associado (PR U1 · U1-06): uma pessoa, uma página.
 *
 * O associado é um contato do núcleo (ADR 0451 D3); o paciente da Saúde é o do Fisio, ligado ao
 * MESMO contato (ADR 0461 D2/0466). Esta classe só junta, pela porta de cada módulo dono, o que
 * cada aba mostra — nenhuma regra de acesso é reescrita aqui:
 *
 *  - Saúde, Documentos e Direitos: a camada da associação do Dossiê do paciente, que é um só e mora
 *    no LinhaCuidado ({@see DossieDaLinha::camadaDaAssociacao}, ADR 0485 D2). Saúde e Documentos
 *    só com o módulo liberado para o usuário, o paciente no alcance dele E o aceite `dossie_saude`
 *    do próprio associado (ADR 0463 D6); Direitos é a seção do Direitos no mesmo dossiê.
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
        if ($contactId <= 0 || ! class_exists(Paciente::class)) {
            return null;
        }
        $id = Paciente::query()->where('contact_id', $contactId)->whereNull('blocked_at')->orderBy('id')->value('id');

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
        if ($contactIds === [] || ! class_exists(Paciente::class)) {
            return [];
        }

        return Paciente::query()->whereIn('contact_id', array_values(array_unique($contactIds)))->whereNull('blocked_at')
            ->orderBy('id')->get(['id', 'contact_id'])
            ->reverse()
            ->mapWithKeys(static fn ($p) => [(int) $p->contact_id => (int) $p->id])
            ->all();
    }

    /** Associado da empresa ligado ao paciente (para Pacientes e Linha de cuidado abrirem a ficha). */
    public function associadoDoPaciente(int $businessId, int $pacienteId): ?int
    {
        if (! class_exists(Paciente::class)) {
            return null;
        }
        $contato = Paciente::query()->whereKey($pacienteId)->value('contact_id');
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
        $camada = class_exists(DossieDaLinha::class)
            ? app(DossieDaLinha::class)->camadaDaAssociacao($paciente, $user, $businessId, $saudeAutorizada)
            : [
                'saude' => ['liberado' => false, 'motivo' => self::SEM_MODULO, 'plano' => null, 'agora' => [], 'href' => null],
                'documentos' => ['liberado' => false, 'motivo' => self::SEM_MODULO, 'itens' => [], 'href' => null],
                'direitos' => ['liberado' => false, 'motivo' => self::SEM_MODULO, 'pedidos' => []],
            ];

        return [
            'paciente_id' => $paciente,
            'saude' => $camada['saude'],
            'documentos' => $camada['documentos'],
            'direitos' => $camada['direitos'],
            'juridico' => $this->juridico($paciente, $user, $businessId),
        ];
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
