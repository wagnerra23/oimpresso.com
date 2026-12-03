<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Assinatura;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Contracts\AssinadorIcpBrasil;
use Modules\LinhaCuidado\Entities\AssinaturaDocumento;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;

/**
 * Serviço único de assinatura ICP-Brasil do prontuário e do laudo conjunto (US-LC-018 · ADR 0472 ·
 * Res. CFM 1.821/2007, que exige a assinatura ICP-Brasil para o prontuário dispensar o papel).
 *
 *  - o módulo dono monta o documento exato ({@see AlvosAssinaveis}); o profissional assina com o
 *    fornecedor credenciado configurado ({@see AssinadorIcpBrasil}); aqui só se guarda o hash;
 *  - só assina quem escreve: registro do conselho conferido ({@see ConferenciaDoConselho});
 *  - documento alterado depois da assinatura: a assinatura vigente é marcada invalidada e o
 *    documento só volta a valer com uma NOVA VERSÃO assinada. A versão anterior fica na trilha.
 */
class AssinaturaDeDocumento
{
    public function __construct(
        private readonly AlvosAssinaveis $alvos,
        private readonly ConferenciaDoConselho $conselho,
    ) {}

    /** Documento exato que o usuário vai assinar (o arquivo que o assinador A1/A3 recebe). */
    public function documento(string $alvo, int $id, Authenticatable $user): DocumentoClinico
    {
        return $this->alvos->resolver($alvo)->paraAssinar($id, $user);
    }

    public function assinar(string $alvo, int $id, Authenticatable $user, string $assinatura): AssinaturaDocumento
    {
        $doc = $this->documento($alvo, $id, $user);
        abort_unless(
            // O número carimbado no documento tem de ser o conferido hoje (quando o documento traz um).
            $this->conselho->podeEscreverNaProfissao($user, $doc->profissao, $doc->businessId, $doc->registro['registro'] ?? null, $doc->registro['uf'] ?? null),
            403,
            $this->conselho->motivo($user, $doc->profissao, $doc->businessId),
        );
        // Fornecedor resolvido na hora (config pode mudar; o controller fica em cache na rota).
        $assinador = app(AssinadorIcpBrasil::class);
        $cert = $assinador->verificar($doc->texto, $assinatura);

        return DB::transaction(function () use ($alvo, $id, $user, $assinatura, $doc, $cert, $assinador) {
            $versoes = AssinaturaDocumento::query()->where('business_id', $doc->businessId)
                ->where('alvo', $alvo)->where('alvo_id', $id)->lockForUpdate()->orderBy('versao')->get();
            $vigente = $versoes->last(fn (AssinaturaDocumento $a) => $a->valida());
            if ($vigente !== null && hash_equals($vigente->documento_hash, $doc->hash())) {
                throw ValidationException::withMessages(['assinatura' => 'Esta versão do documento já está assinada.']);
            }
            if ($vigente !== null) {
                $vigente->forceFill(['invalidada_em' => now()])->save();
            }

            return AssinaturaDocumento::query()->create([
                'business_id' => $doc->businessId,
                'alvo' => $alvo,
                'alvo_id' => $id,
                'versao' => ((int) $versoes->max('versao')) + 1,
                'documento_hash' => $doc->hash(),
                'user_id' => (int) $user->getAuthIdentifier(),
                'conselho' => $doc->registro['conselho'] ?? null,
                'registro' => $doc->registro['registro'] ?? null,
                'uf' => $doc->registro['uf'] ?? null,
                'fornecedor' => $assinador->fornecedor(),
                'certificado_titular' => $cert['titular'],
                'certificado_emissor' => $cert['emissor'],
                'certificado_serial' => $cert['serial'],
                'certificado_validade' => $cert['validade'],
                'cadeia_verificada' => (bool) $cert['cadeia_verificada'],
                'assinatura' => trim($assinatura),
            ]);
        });
    }

    /**
     * Última assinatura de cada documento da lista, para a tela. Com `$hashesAtuais` (id => sha256
     * do documento como está agora), a assinatura vigente cujo documento mudou é invalidada aqui.
     *
     * @param  list<int>  $ids
     * @param  array<int, string>  $hashesAtuais
     * @return array<int, array{situacao: 'valida'|'invalidada', versao: int}>
     */
    public function ultimas(string $alvo, array $ids, int $businessId, array $hashesAtuais = []): array
    {
        if ($ids === []) {
            return [];
        }
        $saida = [];
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $linhas = AssinaturaDocumento::query()->where('business_id', $businessId)->where('alvo', $alvo)
            ->whereIn('alvo_id', $ids)->orderBy('versao')->get();
        foreach ($linhas as $a) {
            $atual = $hashesAtuais[(int) $a->alvo_id] ?? null;
            if ($a->valida() && $atual !== null && ! hash_equals($a->documento_hash, $atual)) {
                $a->forceFill(['invalidada_em' => now()])->save();
            }
            $saida[(int) $a->alvo_id] = ['situacao' => $a->valida() ? 'valida' : 'invalidada', 'versao' => (int) $a->versao];
        }

        return $saida;
    }

    /**
     * Situação da assinatura do documento como ele está agora. Se mudou depois de assinado, a
     * assinatura vigente é marcada invalidada aqui mesmo (e fica assim).
     *
     * @return array{situacao: 'sem_assinatura'|'valida'|'invalidada', versao: int|null, exige_nova_versao: bool, assinada_em: string|null}
     */
    public function situacao(string $alvo, int $id, Authenticatable $user): array
    {
        $doc = $this->alvos->resolver($alvo)->atual($id, $user);
        $versoes = AssinaturaDocumento::query()->where('business_id', $doc->businessId)
            ->where('alvo', $alvo)->where('alvo_id', $id)->orderBy('versao')->get();
        if ($versoes->isEmpty()) {
            return ['situacao' => 'sem_assinatura', 'versao' => null, 'exige_nova_versao' => false, 'assinada_em' => null];
        }
        $ultima = $versoes->last();
        $vigente = $versoes->last(fn (AssinaturaDocumento $a) => $a->valida());
        if ($vigente !== null && ! hash_equals($vigente->documento_hash, $doc->hash())) {
            $vigente->forceFill(['invalidada_em' => now()])->save();
            $vigente = null;
        }

        return $vigente !== null
            ? ['situacao' => 'valida', 'versao' => $vigente->versao, 'exige_nova_versao' => false, 'assinada_em' => $vigente->created_at?->toIso8601String()]
            : ['situacao' => 'invalidada', 'versao' => $ultima->versao, 'exige_nova_versao' => true, 'assinada_em' => $ultima->created_at?->toIso8601String()];
    }
}