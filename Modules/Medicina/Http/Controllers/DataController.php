<?php

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Medicina\Services\MedicinaAcesso;

/**
 * DataController — Modules/Medicina (ADR 0461 · lote 2).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão. O Medicina
 * vive sobre o plano do LinhaCuidado: sem o `linhacuidado_module`, também não abre.
 */
class DataController extends Controller
{
    public const PACOTE = MedicinaAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Medicina (prontuario medico da linha de cuidado; exige a Linha de cuidado)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => MedicinaAcesso::PERMISSAO, 'label' => 'Medicina: acessar o modulo', 'default' => false],
            ['value' => MedicinaAcesso::PERMISSAO_GERIR, 'label' => 'Medicina: cadastrar medicos (CRM)', 'default' => false],
            ['value' => MedicinaAcesso::PERMISSAO_LER, 'label' => 'Medicina: ler o prontuario sem ser medico (sem notas de psiquiatria)', 'default' => false],
        ];
    }

    /** Item "Medicina" no grupo SAÚDE. A mesma regra do middleware ({@see MedicinaAcesso::liberado}). */
    public function modifyAdminMenu(): void
    {
        if (! app(MedicinaAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/medicina'), 'Medicina', [
                'icon' => 'fa fa-stethoscope',
                'active' => request()->segment(1) === 'medicina',
                // Grupo SAÚDE (ADR 0462), ao lado do Fisio e da Linha de cuidado.
                'group' => 'saude',
            ]);
        });
    }
}
