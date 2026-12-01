<?php

namespace Modules\ServicoSocial\Services;

use App\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Sigiloso;
use Modules\ServicoSocial\Entities\Transferencia;

/**
 * Compartimento sigiloso do Serviço Social (US-SS-001 · Res. CFESS 556/2009).
 *
 *  - abre só para assistente social com perfil CRESS ativo: o assistente social do caso lê todos os
 *    registros não lacrados do plano; quem só é custodiante lê os que guarda;
 *  - toda abertura e toda tentativa negada ficam na auditoria;
 *  - no desligamento, o gestor registra a transferência formal: os registros passam ao assistente
 *    social substituto ou, sem substituto, ficam lacrados (ninguém abre) para entrega ao CRESS.
 *    O gestor faz a transferência sem ler o conteúdo.
 */
class CompartimentoSigiloso
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly Auditar $auditar,
    ) {}

    public function podeAbrir(Plano $plano, Authenticatable $user): bool
    {
        if ($this->acesso->perfilAtivo($user, (int) $plano->business_id) === null) {
            return false;
        }

        return $this->acesso->ehAssistenteSocialDoCaso($plano, $user)
            || Sigiloso::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->where('lacrado', false)->where('custodiante_user_id', (int) $user->getAuthIdentifier())->exists();
    }

    /**
     * Registros que o usuário lê. Sem acesso: auditoria de tentativa negada e 403.
     *
     * @return Collection<int, Sigiloso>
     */
    public function abrir(Plano $plano, Authenticatable $user): Collection
    {
        if (! $this->podeAbrir($plano, $user)) {
            $this->auditar->registrar((int) $plano->business_id, $user, 'sigiloso_negado', (int) $plano->id);
            abort(403, 'O compartimento sigiloso é só do assistente social (Res. CFESS 556/2009).');
        }
        $q = Sigiloso::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->where('lacrado', false);
        if (! $this->acesso->ehAssistenteSocialDoCaso($plano, $user)) {
            $q->where('custodiante_user_id', (int) $user->getAuthIdentifier());
        }
        $registros = $q->latest('id')->get();
        $this->auditar->registrar((int) $plano->business_id, $user, 'sigiloso_visto', (int) $plano->id, null, null, ['registros' => $registros->count()]);

        return $registros;
    }

    public function registrar(Plano $plano, Authenticatable $user, string $tipo, string $texto): Sigiloso
    {
        if (! $this->acesso->ehAssistenteSocialDoCaso($plano, $user)) {
            $this->auditar->registrar((int) $plano->business_id, $user, 'sigiloso_negado', (int) $plano->id, null, null, ['tentativa' => 'registrar']);
            abort(403, 'Só o assistente social do caso escreve no compartimento sigiloso.');
        }
        $uid = (int) $user->getAuthIdentifier();
        $s = Sigiloso::query()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'tipo' => $tipo, 'texto' => $texto, 'autor_user_id' => $uid, 'custodiante_user_id' => $uid,
        ]);
        $this->auditar->registrar((int) $plano->business_id, $user, 'sigiloso_criado', (int) $plano->id, 'sigiloso', (int) $s->id);

        return $s;
    }

    /** Desligamento com transferência formal (Res. CFESS 556/2009). */
    public function desligar(Perfil $perfil, Authenticatable $gestor, string $destino, ?int $paraUserId, string $motivo): Transferencia
    {
        if (! $perfil->ativo()) {
            throw ValidationException::withMessages(['perfil' => 'Este assistente social já foi desligado.']);
        }
        $biz = (int) $perfil->business_id;
        if ($destino === 'assistente_social') {
            $para = $paraUserId === null ? null : Perfil::query()->ativos()->where('business_id', $biz)->where('user_id', $paraUserId)->first();
            if ($para === null || (int) $para->user_id === (int) $perfil->user_id) {
                throw ValidationException::withMessages(['para_user_id' => 'Escolha outro assistente social com perfil CRESS ativo nesta empresa.']);
            }
        } else {
            $paraUserId = null;
        }

        return DB::transaction(function () use ($perfil, $gestor, $destino, $paraUserId, $motivo, $biz) {
            $registros = Sigiloso::query()->where('business_id', $biz)->where('custodiante_user_id', $perfil->user_id)->where('lacrado', false)->get();
            foreach ($registros as $s) {
                $s->fill($destino === 'lacrado' ? ['custodiante_user_id' => null, 'lacrado' => true] : ['custodiante_user_id' => $paraUserId])->save();
            }
            $t = Transferencia::query()->create([
                'business_id' => $biz, 'perfil_id' => $perfil->id, 'de_user_id' => $perfil->user_id, 'para_user_id' => $paraUserId,
                'destino' => $destino, 'motivo' => $motivo, 'registros' => $registros->count(), 'feita_por' => (int) $gestor->getAuthIdentifier(),
            ]);
            $perfil->fill(['situacao' => 'desligado', 'desligado_em' => now()])->save();
            $this->auditar->registrar($biz, $gestor, 'desligamento', null, 'perfil', (int) $perfil->id, [
                'destino' => $destino, 'para_user_id' => $paraUserId, 'registros' => $registros->count(),
            ]);

            return $t;
        });
    }

    public function nomeDoUsuario(?int $userId): string
    {
        if ($userId === null) {
            return '—';
        }
        $u = User::query()->find($userId, ['id', 'first_name', 'last_name']);

        return $u !== null ? trim($u->first_name.' '.$u->last_name) : 'Usuário #'.$userId;
    }
}
