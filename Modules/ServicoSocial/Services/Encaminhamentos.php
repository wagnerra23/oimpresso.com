<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Direitos\Services\ChecklistDireitos;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Entities\Encaminhamento;

/**
 * Checklist de direitos com encaminhamentos à rede (US-SS-004). As REGRAS são do Modules/Direitos
 * ({@see ChecklistDireitos}, explícitas e versionadas): o ServicoSocial não tem catálogo próprio, só
 * encaminha. O assistente social marca as respostas, vê os direitos que podem se aplicar e encaminha cada um
 * à rede; o encaminhamento guarda a versão da regra e as respostas que o sustentaram, e anda de "enviado" até
 * "atendido" ou "não atendido", com o retorno da rede.
 *
 * Só o assistente social do caso escreve ({@see ServicoSocialAcesso::podeEscreverNoCaso()}). Cada mudança vai
 * para a auditoria do Serviço Social. O resultado é "pode se aplicar", nunca "tem direito".
 */
class Encaminhamentos
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly Auditar $auditar,
    ) {}

    /**
     * Respostas válidas do checklist (só chaves conhecidas e valores booleanos).
     *
     * @param  array<string, mixed>  $respostas
     * @return array<string, bool>
     */
    public function respostas(array $respostas): array
    {
        $validas = [];
        foreach (array_column(ChecklistDireitos::perguntas(), 'chave') as $chave) {
            $v = $respostas[$chave] ?? null;
            if (is_bool($v) || in_array($v, ['0', '1', 0, 1], true)) {
                $validas[$chave] = (bool) $v;
            }
        }

        return $validas;
    }

    /** Destino padrão na rede para o direito (config `servicosocial.encaminhamentos.destinos`). */
    public function destinoPadrao(string $direito): string
    {
        return (string) config("servicosocial.encaminhamentos.destinos.{$direito}", '');
    }

    /** @param  array<string, mixed>  $respostas */
    public function encaminhar(Plano $plano, Authenticatable $user, string $direito, array $respostas, ?string $destino): Encaminhamento
    {
        $this->exigirEscrita($plano, $user);
        $r = $this->respostas($respostas);
        if (! in_array($direito, ChecklistDireitos::avaliar($r), true)) {
            throw ValidationException::withMessages(['direito' => 'Pelas respostas marcadas, este direito não se aplica pela regra do checklist.']);
        }
        $destino = trim((string) $destino) !== '' ? mb_substr(trim((string) $destino), 0, 80) : $this->destinoPadrao($direito);
        if ($destino === '') {
            throw ValidationException::withMessages(['destino' => 'Informe para onde na rede vai o encaminhamento.']);
        }

        return DB::transaction(function () use ($plano, $user, $direito, $r, $destino) {
            $e = Encaminhamento::query()->create([
                'business_id' => (int) $plano->business_id,
                'plano_id' => (int) $plano->id,
                'paciente_id' => (int) $plano->paciente_id,
                'direito' => $direito,
                'regra_versao' => ChecklistDireitos::VERSAO,
                'respostas' => $r,
                'destino' => $destino,
                'situacao' => 'enviado',
                'created_by' => (int) $user->getAuthIdentifier(),
            ]);
            $this->auditar->registrar((int) $plano->business_id, $user, 'encaminhamento_criado', (int) $plano->id, 'encaminhamento', (int) $e->id,
                ['direito' => $direito, 'regra_versao' => ChecklistDireitos::VERSAO]);

            return $e;
        });
    }

    public function atualizar(Plano $plano, Encaminhamento $e, Authenticatable $user, string $situacao, ?string $retorno, ?string $retornoEm): Encaminhamento
    {
        $this->exigirEscrita($plano, $user);
        if (! in_array($situacao, Encaminhamento::SITUACOES[$e->situacao] ?? [], true)) {
            throw ValidationException::withMessages(['situacao' => 'De "'.(Encaminhamento::ROTULOS[$e->situacao] ?? $e->situacao).'" o encaminhamento não vai para "'.(Encaminhamento::ROTULOS[$situacao] ?? $situacao).'".']);
        }
        $retorno = trim((string) $retorno);
        $final = Encaminhamento::SITUACOES[$situacao] === [];
        if ($final && $retorno === '') {
            throw ValidationException::withMessages(['retorno' => 'Registre o retorno da rede para encerrar o encaminhamento.']);
        }
        $em = null;
        if ($retornoEm !== null && $retornoEm !== '') {
            try {
                $em = Carbon::parse($retornoEm)->startOfDay();
            } catch (\Throwable) {
                throw ValidationException::withMessages(['retorno_em' => 'Informe a data do retorno.']);
            }
            if ($em->isAfter(now()->endOfDay())) {
                throw ValidationException::withMessages(['retorno_em' => 'A data do retorno não pode ser no futuro.']);
            }
        }

        return DB::transaction(function () use ($plano, $e, $user, $situacao, $retorno, $em, $final) {
            $de = $e->situacao;
            $e->situacao = $situacao;
            if ($retorno !== '') {
                $e->retorno = mb_substr($retorno, 0, 5000);
            }
            $e->retorno_em = $em ?? ($final ? now()->startOfDay() : $e->retorno_em);
            $e->atualizado_por = (int) $user->getAuthIdentifier();
            $e->save();
            $this->auditar->registrar((int) $plano->business_id, $user, 'encaminhamento_atualizado', (int) $plano->id, 'encaminhamento', (int) $e->id,
                ['de' => $de, 'para' => $situacao]);

            return $e;
        });
    }

    /** Catálogo para a tela: perguntas, direitos (título e destino padrão) e a versão da regra. @return array<string, mixed> */
    public function catalogo(): array
    {
        return [
            'versao' => ChecklistDireitos::VERSAO,
            'perguntas' => array_map(static fn (array $p) => ['chave' => $p['chave'], 'texto' => $p['texto']], ChecklistDireitos::perguntas()),
            'direitos' => array_map(fn (array $d) => [
                'chave' => $d['chave'], 'titulo' => $d['titulo'], 'sim' => $d['sim'], 'nao' => $d['nao'], 'destino' => $this->destinoPadrao($d['chave']),
            ], ChecklistDireitos::direitos()),
        ];
    }

    private function exigirEscrita(Plano $plano, Authenticatable $user): void
    {
        abort_unless($this->acesso->podeEscreverNoCaso($plano, $user), 403, 'Só o assistente social do caso encaminha.');
    }
}
