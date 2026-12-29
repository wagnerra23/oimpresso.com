<?php

declare(strict_types=1);

namespace App\Services\DadosFicticios;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Diz se uma empresa pode receber dado fictício.
 *
 * Só pode a empresa de teste (`app.test_business_id`) ou a que já teve os dados levados para outra pelo
 * `empresa:migrar`. A empresa 1 continua recusada até a mudança para a 247 estar gravada, e volta a ser recusada
 * se a mudança for desfeita.
 */
class Trava
{
    public function __construct(private readonly int $empresa)
    {
    }

    /** @return list<string> motivos para não mexer nesta empresa; vazio = liberada */
    public function empresa(): array
    {
        if (! DB::table('business')->where('id', $this->empresa)->exists()) {
            return ["A empresa {$this->empresa} não existe."];
        }
        // Protegida nunca passa por este atalho, mesmo configurada por engano como empresa de teste.
        $protegida = in_array($this->empresa, (array) config('app.protected_business_ids', []), true);
        if (! $protegida && $this->empresa === (int) config('app.test_business_id')) {
            return [];
        }
        $mudanca = $this->dataDaMudanca();
        if ($mudanca === null) {
            return ["A empresa {$this->empresa} tem dados reais: os dados dela ainda não foram levados para outra empresa."];
        }

        // A mudança leva tudo. O que é mais antigo do que ela e ainda está aqui é dado real que ficou para trás.
        $motivos = [];
        foreach (['transactions' => 'vendas ou compras', 'fin_titulos' => 'títulos', 'contacts' => 'clientes ou fornecedores'] as $tabela => $nome) {
            $sobra = DB::table($tabela)->where('business_id', $this->empresa)
                ->when($tabela === 'contacts', fn ($q) => $q->where('is_default', 0))
                ->where(fn ($q) => $q->whereNull('created_at')->orWhere('created_at', '<', $mudanca))->count();
            if ($sobra > 0) {
                $motivos[] = "Ainda há {$sobra} {$nome} de antes da mudança.";
            }
        }

        return $motivos;
    }

    /** O que faria um teste virar nota, cobrança ou mensagem de verdade. @return list<string> */
    public function envios(): array
    {
        $da = fn (string $tabela) => DB::table($tabela)->where('business_id', $this->empresa);
        $negocio = DB::table('business')->where('id', $this->empresa)->first(['ambiente', 'common_settings']);
        $regua = json_decode((string) ($negocio->common_settings ?? ''), true)['financeiro_regua_cobranca'] ?? [];
        $ligado = static fn (string $chave): bool => filter_var($regua[$chave] ?? false, FILTER_VALIDATE_BOOLEAN);

        return array_keys(array_filter([
            'A NF-e está em produção: passe para homologação.' => (int) ($negocio->ambiente ?? 2) === 1,
            'A emissão automática de nota está ligada.' => $da('nfe_business_configs')->where('auto_emission_enabled', 1)->exists(),
            'A NFS-e está em produção: passe para homologação.' => $da('nfse_provider_configs')->whereNull('deleted_at')->where('ambiente', 'producao')->exists(),
            'Há credencial de banco ou gateway ativa em produção.' => $da('payment_gateway_credentials')->where('ativo', 1)->where('ambiente', 'production')->exists(),
            'Há canal de atendimento ativo (WhatsApp, e-mail ou rede social).' => $da('channels')->where('status', 'active')->exists(),
            'A régua de cobrança ou o envio ao emitir está ligado.' => $ligado('ativo') || $ligado('ao_emitir'),
        ]));
    }

    private function dataDaMudanca(): ?string
    {
        try {
            $data = DB::table('empresa_migracoes')->where('origem_id', $this->empresa)->where('situacao', 'feita')->max('created_at');
        } catch (QueryException $e) {
            if ($e->getCode() !== '42S02') { // 42S02 = a tabela ainda não existe, então nenhuma mudança foi feita
                throw $e;
            }
            $data = null;
        }

        return $data === null ? null : (string) $data;
    }
}
