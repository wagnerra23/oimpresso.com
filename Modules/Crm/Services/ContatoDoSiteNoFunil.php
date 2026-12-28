<?php

declare(strict_types=1);

namespace Modules\Crm\Services;

use App\Contracts\Crm\RecebeContatoDoSite;
use App\Tenancy\ContextoEmpresa;
use Modules\Crm\Entities\FormularioCaptura;
use Modules\Crm\Services\Vendas\RecursosDeVendas;

/**
 * Leva o contato do site público ao funil pela mesma {@see CapturaDeLead} do formulário externo.
 *
 * Nasce desligado: sem `CRM_SITE_FORMULARIO_CHAVE`, com formulário inativo ou com o recurso
 * "Formulário do site" desligado na empresa, devolve false e nada é gravado.
 */
final class ContatoDoSiteNoFunil implements RecebeContatoDoSite
{
    public function __construct(
        private readonly CapturaDeLead $captura,
        private readonly RecursosDeVendas $recursos,
        private readonly ContextoEmpresa $contexto,
    ) {}

    public function receber(array $contato): bool
    {
        $chave = trim((string) config('crm.site_formulario_chave', ''));
        if ($chave === '') {
            return false;
        }

        // SUPERADMIN: rota pública. Um visitante logado em outra empresa não pode esconder o formulário;
        // a empresa sai da chave configurada no servidor e vai explícita daqui em diante.
        $form = FormularioCaptura::withoutGlobalScopes()->where('chave', $chave)->where('ativo', true)->first();
        if ($form === null) {
            return false;
        }
        $biz = (int) $form->business_id;
        if (! config('crm.captura_lead_enabled', false) && ! $this->recursos->ligado($biz, 'formulario_do_site')) {
            return false;
        }

        $this->contexto->comEmpresa($biz, fn () => $this->captura->capturar($form, [
            'nome' => (string) $contato['name'],
            'email' => $contato['email'] ?? null,
            'telefone' => $contato['mobile'] ?? null,
            'mensagem' => $contato['message'] ?? null,
        ], []));

        return true;
    }
}
