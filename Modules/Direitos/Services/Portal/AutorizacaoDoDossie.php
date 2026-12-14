<?php

namespace Modules\Direitos\Services\Portal;

use Modules\Direitos\Services\DireitosAcesso;
use Modules\Direitos\Services\ExportacaoDoDossie;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\NucleoPaciente\Contracts\AutorizacoesDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * A autorização para exportar o dossiê de direitos, na tela de autorizações do app do paciente
 * (US-DIREITOS-009 · ADR 0488 D4). Registrada em `nucleopaciente.portal_autorizacoes` pelo ServiceProvider
 * do Direitos. Só aparece quando a empresa tem o pacote do Direitos e a pessoa tem plano na linha de
 * cuidado. A empresa vem do paciente, que veio do token assinado do app.
 */
class AutorizacaoDoDossie implements AutorizacoesDoPortal
{
    public function __construct(
        private readonly DireitosAcesso $acesso,
        private readonly ExportacaoDoDossie $exportacao,
    ) {}

    public function origem(): string
    {
        return 'direitos';
    }

    public function autorizacoes(Paciente $paciente): array
    {
        if (! $this->seAplica($paciente)) {
            return [];
        }

        return [[
            'finalidade' => ExportacaoDoDossie::FINALIDADE,
            'titulo' => 'Levar o meu dossiê de direitos para fora do sistema',
            'detalhe' => 'A equipe pode baixar em PDF os seus pedidos, prazos e documentos gerados para entregar onde você pedir. Cada vez que baixar fica registrado.',
            'ativo' => $this->exportacao->autorizado((int) $paciente->business_id, (int) $paciente->id),
            'mudavel' => true,
            'origem_nome' => 'Meus direitos',
        ]];
    }

    public function mudar(Paciente $paciente, string $finalidade, bool $ligar): bool
    {
        if ($finalidade !== ExportacaoDoDossie::FINALIDADE || ! $this->seAplica($paciente)) {
            return false;
        }
        if ($ligar) {
            $this->exportacao->autorizar((int) $paciente->business_id, (int) $paciente->id, 'app');
        } else {
            $this->exportacao->revogar((int) $paciente->business_id, (int) $paciente->id);
        }

        return true;
    }

    private function seAplica(Paciente $paciente): bool
    {
        $biz = (int) $paciente->business_id;

        // SUPERADMIN: empresa do paciente (token assinado do app); só confere se há plano dele nela.
        return $this->acesso->pacoteAtivo($biz)
            && Plano::withoutGlobalScopes()->where('business_id', $biz)->where('paciente_id', (int) $paciente->id)->exists();
    }
}
