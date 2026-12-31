<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Services\Recursos\MesFechado;

/** Reabre a partir de um mês, com motivo e quem pediu guardados (US-FIN-100). */
final class ReabrirMes extends Rotina
{
    public function chave(): string
    {
        return 'fechar_mes';
    }

    public function paraFazer(): array
    {
        return ['business_settings.access'];
    }

    public function nome(): string
    {
        return 'Reabrir o mês';
    }

    public function descricao(): string
    {
        return 'Volta a permitir lançamento a partir do mês escolhido. Fica registrado quem reabriu e por quê.';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Reabrir a partir de', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => app(MesFechado::class)->ultimo($biz)],
            ['nome' => 'motivo', 'rotulo' => 'Motivo', 'tipo' => 'texto', 'obrigatorio' => true]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $ultimo = $this->conta($biz, $d);

        return $this->quadro(['Hoje', 'Depois'], [["Fechado até {$ultimo}", "Aberto a partir de {$d['mes']}"]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $this->conta($biz, $d);
        app(MesFechado::class)->reabrir($biz, (string) $d['mes'], trim((string) $d['motivo']), (int) $quem->id);

        return "Reaberto a partir de {$d['mes']}: ".trim((string) $d['motivo']);
    }

    private function conta(int $biz, array $d): string
    {
        $ultimo = app(MesFechado::class)->ultimo($biz) ?? throw new \DomainException('Nenhum mês está fechado.');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($d['mes'] ?? '')) || $d['mes'] > $ultimo) {
            throw new \DomainException("Escolha um mês até {$ultimo}.");
        }
        if (trim((string) ($d['motivo'] ?? '')) === '') {
            throw new \DomainException('Escreva o motivo.');
        }

        return $ultimo;
    }
}
