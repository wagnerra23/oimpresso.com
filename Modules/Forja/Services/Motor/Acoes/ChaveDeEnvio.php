<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Services\FeatureFlagService;
use Modules\Forja\Entities\Motor\Politica;

/**
 * As travas do envio ao cliente final (ADR 0497 item 7, aceita em 2026-12-12).
 *
 * Duas chaves, as duas precisam estar ligadas:
 * 1. `config('projectmgmt.motor.envio_cliente')`: a chave geral do sistema (ligada desde a 0497);
 * 2. `forja_motor_politicas.envio_cliente`: a chave da EMPRESA, que o dono liga na tela.
 *    Desligada por padrão. Empresa sem política = desligada.
 *
 * E uma lista: `config('projectmgmt.motor.envio_cliente_acoes')`. Ação fora da lista nunca
 * envia, mesmo com as duas chaves ligadas e o texto aprovado.
 *
 * Mensagem a FORNECEDOR, FUNCIONÁRIO ou PARCEIRO (rascunho para qualquer pessoa, onda B) tem
 * chaves próprias, separadas da do cliente ({@see estadoParaPessoa()}): a geral
 * `projectmgmt.motor.envio_pessoas` e a da empresa por tipo (`envio_fornecedor`,
 * `envio_funcionario`, `envio_parceiro`), todas da empresa desligadas por padrão. Ligar uma não liga
 * as outras, nem a do cliente.
 *
 * Etapa 5 da tela única da Jana ("o sim que executa", RUNBOOK-tela-unica): algumas ações entram
 * na lista só na empresa com a chave própria ligada ({@see LISTA_POR_EMPRESA}, GrowthBook por
 * `business_id`, desligada por padrão) e só com o sim do dono NAQUELE cartão: o "faz e me avisa"
 * (degrau e regra de envio) continua lendo só a lista fixa ({@see acaoNaLista()}) e nunca as manda.
 */
final class ChaveDeEnvio
{
    /** Tipo de destinatário => coluna da chave da empresa em `forja_motor_politicas`. */
    public const COLUNA_DA_PESSOA = [
        'fornecedor'  => 'envio_fornecedor',
        'funcionario' => 'envio_funcionario',
        'parceiro'    => 'envio_parceiro',
    ];

    /** Como a tela chama cada grupo de destinatários ("o envio a fornecedores"). */
    public const ROTULO_DAS_PESSOAS = [
        'fornecedor'  => 'fornecedores',
        'funcionario' => 'funcionários',
        'parceiro'    => 'parceiros',
    ];

    /** @return array{ligado: bool, motivo: ?string} */
    public function estado(int $businessId): array
    {
        if ($businessId <= 0) {
            return ['ligado' => false, 'motivo' => 'empresa_invalida'];
        }
        if (! $this->sistemaLigado()) {
            return ['ligado' => false, 'motivo' => 'O envio ao cliente está desligado no sistema.'];
        }
        if (! $this->empresaLigada($businessId)) {
            return ['ligado' => false, 'motivo' => 'O envio ao cliente está desligado na política da empresa: o dono liga na tela Decisões do dia.'];
        }

        return ['ligado' => true, 'motivo' => null];
    }

    public function ligado(int $businessId): bool
    {
        return $this->estado($businessId)['ligado'];
    }

    public function sistemaLigado(): bool
    {
        if (config('projectmgmt.motor.envio_cliente', false) !== true) {
            return false;
        }

        return true;
    }

    public function empresaLigada(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();

        return $politica !== null && (bool) $politica->getAttribute('envio_cliente');
    }

    /**
     * As chaves da mensagem a fornecedor, funcionário ou parceiro: a geral do sistema
     * (`envio_pessoas`) e a da empresa para aquele tipo. Tipo desconhecido = desligado.
     *
     * @return array{ligado: bool, motivo: ?string}
     */
    public function estadoParaPessoa(int $businessId, string $tipo): array
    {
        if ($businessId <= 0) {
            return ['ligado' => false, 'motivo' => 'empresa_invalida'];
        }
        if (! isset(self::COLUNA_DA_PESSOA[$tipo])) {
            return ['ligado' => false, 'motivo' => 'Destinatário sem tipo conhecido: nada sai.'];
        }
        if (! $this->sistemaPessoasLigado()) {
            return ['ligado' => false, 'motivo' => 'O envio a '.self::ROTULO_DAS_PESSOAS[$tipo].' está desligado no sistema.'];
        }
        if (! $this->pessoaLigadaNaEmpresa($businessId, $tipo)) {
            return ['ligado' => false, 'motivo' => 'O envio a '.self::ROTULO_DAS_PESSOAS[$tipo].' está desligado na política da empresa: o dono liga na tela Decisões do dia.'];
        }

        return ['ligado' => true, 'motivo' => null];
    }

    public function pessoaLigada(int $businessId, string $tipo): bool
    {
        return $this->estadoParaPessoa($businessId, $tipo)['ligado'];
    }

    public function sistemaPessoasLigado(): bool
    {
        return config('projectmgmt.motor.envio_pessoas', false) === true;
    }

    /** Só a chave da empresa para aquele tipo (o interruptor da tela). */
    public function pessoaLigadaNaEmpresa(int $businessId, string $tipo): bool
    {
        $coluna = self::COLUNA_DA_PESSOA[$tipo] ?? null;
        if ($businessId <= 0 || $coluna === null) {
            return false;
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();

        return $politica !== null && (bool) $politica->getAttribute($coluna);
    }

    /**
     * Ação => chave por empresa (GrowthBook, `business_id`). Fora da lista fixa, a ação só manda com
     * a chave ligada na empresa e o sim do dono no cartão ({@see acaoNaListaDaEmpresa()}).
     */
    public const LISTA_POR_EMPRESA = [
        'avisar_atraso_os'  => 'janaSimAvisoAtrasoOs',
        'lembrar_orcamento' => 'janaSimLembrarOrcamento',
        'reativar_cliente'  => 'janaSimReativarCliente',
    ];

    /**
     * A ação manda mensagem nesta empresa quando o DONO aprova o cartão: está na lista fixa, ou é de
     * {@see LISTA_POR_EMPRESA} com a chave ligada na empresa. Chave sem resposta = desligada.
     */
    public function acaoNaListaDaEmpresa(string $acaoTipo, int $businessId): bool
    {
        if ($this->acaoNaLista($acaoTipo)) {
            return true;
        }
        $flag = self::LISTA_POR_EMPRESA[$acaoTipo] ?? null;
        if ($flag === null || $businessId <= 0) {
            return false;
        }
        try {
            return app(FeatureFlagService::class)->isOn($flag, ['business_id' => $businessId]);
        } catch (\Throwable) {
            return false;
        }
    }

    /** A ação está na lista fixa das que podem mandar mensagem ao cliente (vale também para o "faz e me avisa"). */
    public function acaoNaLista(string $acaoTipo): bool
    {
        return in_array($acaoTipo, self::acoesDaLista(), true);
    }

    /** @return list<string> as ações de `config('projectmgmt.motor.envio_cliente_acoes')` */
    public static function acoesDaLista(): array
    {
        return array_values(array_filter(
            (array) config('projectmgmt.motor.envio_cliente_acoes', []),
            static fn ($a): bool => is_string($a) && $a !== '',
        ));
    }
}
