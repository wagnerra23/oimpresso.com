<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Entities\FichaSocioeconomica;

/**
 * Ficha socioeconômica compatível com o CadÚnico (US-SS-005). O assistente social digita o que está na folha
 * resumo do CadÚnico: não há API, então não há integração automática nem consulta ao governo. Só inclusão:
 * cada registro é uma linha nova e a vigente é a mais recente; a ficha anterior continua no histórico.
 *
 * Só o assistente social do caso registra e lê ({@see ServicoSocialAcesso::podeEscreverNoCaso()} para
 * escrever; o caso já exige o papel para abrir). Cada registro vai para a auditoria (só ids).
 */
class FichasSocioeconomicas
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly Auditar $auditar,
    ) {}

    /** @param  array<string, mixed>  $dados  já validado pelo controller */
    public function registrar(Plano $plano, Authenticatable $user, array $dados): FichaSocioeconomica
    {
        abort_unless($this->acesso->podeEscreverNoCaso($plano, $user), 403, 'Só o assistente social do caso registra a ficha.');

        return DB::transaction(function () use ($plano, $user, $dados) {
            $codigo = trim((string) ($dados['codigo_familiar'] ?? ''));
            $obs = trim((string) ($dados['observacao'] ?? ''));
            $f = FichaSocioeconomica::query()->create([
                'business_id' => (int) $plano->business_id,
                'plano_id' => (int) $plano->id,
                'paciente_id' => (int) $plano->paciente_id,
                'codigo_familiar' => $codigo !== '' ? $codigo : null,
                'cadunico_atualizado_em' => $dados['cadunico_atualizado_em'],
                'pessoas' => (int) $dados['pessoas'],
                'renda_per_capita' => round((float) $dados['renda_per_capita'], 2),
                'faixa' => $dados['faixa'] ?? null,
                'beneficios' => array_values(array_unique(array_map('strval', (array) ($dados['beneficios'] ?? [])))),
                'moradia' => $dados['moradia'] ?? null,
                'observacao' => $obs !== '' ? $obs : null,
                'autor_user_id' => (int) $user->getAuthIdentifier(),
            ]);
            $this->auditar->registrar((int) $plano->business_id, $user, 'ficha_registrada', (int) $plano->id, 'ficha', (int) $f->id);

            return $f;
        });
    }

    /** A ficha vigente (mais recente) do plano, ou null. */
    public function vigente(Plano $plano): ?FichaSocioeconomica
    {
        return FichaSocioeconomica::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->latest('id')->first();
    }

    /** O CadÚnico está desatualizado? (config `servicosocial.cadunico.validade_meses`). */
    public function desatualizada(FichaSocioeconomica $f): bool
    {
        return $f->cadunico_atualizado_em->copy()->addMonths((int) config('servicosocial.cadunico.validade_meses', 24))->isBefore(now()->startOfDay());
    }

    /** @return array<string, mixed>|null */
    public function paraTela(Plano $plano): ?array
    {
        $f = $this->vigente($plano);
        if ($f === null) {
            return null;
        }

        return [
            'id' => $f->id,
            'codigo_familiar' => $f->codigo_familiar,
            'cadunico_atualizado_em' => $f->cadunico_atualizado_em->toDateString(),
            'desatualizada' => $this->desatualizada($f),
            'pessoas' => $f->pessoas,
            'renda_per_capita' => (float) $f->renda_per_capita,
            'faixa' => $f->faixa,
            'beneficios' => $f->beneficios,
            'moradia' => $f->moradia,
            'observacao' => $f->observacao,
            'em' => $f->created_at?->toIso8601String(),
            'registros' => FichaSocioeconomica::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->count(),
        ];
    }
}
