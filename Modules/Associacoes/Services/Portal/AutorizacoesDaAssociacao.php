<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\NucleoPaciente\Contracts\AutorizacoesDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * As autorizações da associação na tela de autorizações do app do paciente (ADR 0488 D4 · US-NP-018
 * passo d). Registrado em `nucleopaciente.portal_autorizacoes` pelo ServiceProvider do Associacoes.
 *
 * Cada finalidade aparece separada, com liga e desliga próprio, e grava pelo MESMO serviço da área
 * (`Consentimentos`, canal `app`): retirar vale na hora (o dossiê da associação relê o aceite). A filiação
 * (`associada`) aparece, mas só a associação a encerra. Vazio quando a pessoa não é associada ativa nesta
 * empresa ou o pacote está desligado. A empresa vem do paciente, que veio do token assinado.
 */
class AutorizacoesDaAssociacao implements AutorizacoesDoPortal
{
    /** Textos que a pessoa lê, os mesmos da área da associação (Membro.tsx). */
    private const TEXTOS = [
        Consentimentos::ASSOCIADA => ['Fazer parte da associação', 'É o que mantém você como associada. Para sair, fale com a sua associação.'],
        Consentimentos::WHATSAPP => ['Receber avisos da associação pelo WhatsApp', 'A associação manda avisos e convites para o seu celular.'],
        Consentimentos::DOSSIE_SAUDE => ['Mostrar minha saúde à associação', 'A associação vê o seu CID, a sua dor de 0 a 10 e o seu laudo. Sem esta autorização, ela vê só presença, etapas e documentos.'],
    ];

    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly Consentimentos $consentimentos,
    ) {}

    public function origem(): string
    {
        return 'associacao';
    }

    public function autorizacoes(Paciente $paciente): array
    {
        $a = $this->associada($paciente);
        if ($a === null) {
            return [];
        }
        $nome = (string) (Associacao::withoutGlobalScopes() // SUPERADMIN: empresa do paciente (token assinado).
            ->where('business_id', (int) $a->business_id)->whereKey($a->associacao_id)->value('nome') ?? 'Sua associação');
        $saida = [];
        foreach ($this->consentimentos->finalidades() as $f) {
            [$titulo, $detalhe] = self::TEXTOS[$f] ?? [$f, ''];
            $saida[] = [
                'finalidade' => $f,
                'titulo' => $titulo,
                'detalhe' => $detalhe,
                'ativo' => $this->consentimentos->vigente($a, $f),
                'mudavel' => $f !== Consentimentos::ASSOCIADA,
                'origem_nome' => $nome,
            ];
        }

        return $saida;
    }

    public function mudar(Paciente $paciente, string $finalidade, bool $ligar): bool
    {
        $a = $this->associada($paciente);
        if ($a === null || $finalidade === Consentimentos::ASSOCIADA || $this->consentimentos->versaoVigente($finalidade) === null) {
            return false;
        }
        if ($ligar) {
            $this->consentimentos->conceder($a, $finalidade, 'app');
        } else {
            $this->consentimentos->revogar($a, $finalidade);
        }

        return true;
    }

    private function associada(Paciente $paciente): ?Associada
    {
        $biz = (int) $paciente->business_id;
        if (! $this->acesso->pacoteAtivo($biz)) {
            return null;
        }

        return Associada::withoutGlobalScopes() // SUPERADMIN: app público; empresa e contato vêm do paciente do token.
            ->where('business_id', $biz)
            ->where('contact_id', (int) $paciente->contact_id)
            ->where('situacao', 'ativa')
            ->first();
    }
}
