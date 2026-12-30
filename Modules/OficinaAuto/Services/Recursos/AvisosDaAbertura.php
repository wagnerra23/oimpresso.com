<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Domain\Oficina\PlacaVeiculo;
use App\Services\Acesso\ContasDaPessoa;
use Illuminate\Support\Facades\DB;

/** O que o atendente precisa saber antes de abrir a OS. Cada aviso só aparece se a função dele estiver ligada. */
final class AvisosDaAbertura
{
    public function __construct(private readonly RecursosDaOficina $recursos) {}

    /** @return list<array{tipo:string,texto:string}> */
    public function listar(int $businessId, ?int $vehicleId, ?int $contactId, ?int $km): array
    {
        $ligados = array_flip($this->recursos->ligados($businessId));
        $veiculo = $vehicleId === null ? null : DB::table('vehicles')->where('business_id', $businessId)->where('id', $vehicleId)->first();
        $contactId ??= $veiculo?->contact_id;
        $avisos = [];

        if (isset($ligados['controle'])) {
            $divida = $contactId === null ? null : $this->divida($businessId, (int) $contactId);
            if ($divida !== null && $divida['vencido'] > 0) {
                $avisos[] = ['tipo' => 'divida', 'texto' => 'Cliente com '.self::reais($divida['vencido']).' em contas vencidas.'];
            }
            if ($divida !== null && $divida['limite'] !== null && $divida['aberto'] > $divida['limite']) {
                $avisos[] = ['tipo' => 'limite', 'texto' => 'Cliente acima do limite: '.self::reais($divida['aberto']).' em aberto para um limite de '.self::reais($divida['limite']).'.'];
            }
            $ultimo = $vehicleId === null ? null : $this->ultimoKm($businessId, $vehicleId);
            if ($km !== null && $ultimo !== null && $km < $ultimo) {
                $avisos[] = ['tipo' => 'km', 'texto' => self::textoKm($km, $ultimo)];
            }
        }
        if ($veiculo !== null && isset($ligados['orcamento'])) {
            foreach (app(OrcamentoDaOs::class)->recusados($businessId, (int) $veiculo->id) as $r) {
                $avisos[] = ['tipo' => 'recusado', 'texto' => ($r->seguranca ? 'Item de segurança recusado: ' : 'Recusado antes: ').$r->descricao.', '.self::reais((float) $r->valor_total).'.'];
            }
        }
        if ($veiculo !== null && isset($ligados['garantia'])) {
            foreach (app(GarantiaDaOs::class)->doVeiculo($businessId, (int) $veiculo->id, $km) as $g) {
                $avisos[] = ['tipo' => $g['vigente'] ? 'garantia' : 'garantia_vencida', 'texto' => ($g['vigente'] ? 'Na garantia até ' : 'Garantia venceu em ')
                    .$g['ate'].': '.$g['descricao'].' (OS '.$g['os'].').'];
            }
        }
        if ($veiculo !== null && isset($ligados['frota'])) {
            foreach (app(PlanosDeManutencao::class)->vencidos($businessId, (int) $veiculo->id, $km) as $p) {
                $avisos[] = ['tipo' => 'plano', 'texto' => "Manutenção vencida: {$p['descricao']} ({$p['motivo']})."];
            }
        }

        return $avisos;
    }

    /** @return array{aberto:float,vencido:float,limite:?float} */
    public function divida(int $businessId, int $contactId): array
    {
        $titulos = ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $businessId)->where('tipo', 'receber')->where('cliente_id', $contactId)
            ->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at'), $businessId);
        $limite = DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->value('credit_limit');

        return ['aberto' => round((float) (clone $titulos)->sum('valor_aberto'), 2),
            'vencido' => round((float) $titulos->where('vencimento', '<', now()->toDateString())->sum('valor_aberto'), 2),
            'limite' => $limite === null ? null : (float) $limite];
    }

    public function ultimoKm(int $businessId, int $vehicleId, ?int $exceto = null): ?int
    {
        $km = DB::table('service_orders')->where('business_id', $businessId)->where('vehicle_id', $vehicleId)->whereNull('deleted_at')
            ->where('status', '!=', 'cancelada')->when($exceto !== null, fn ($q) => $q->where('id', '!=', $exceto))->max('mileage_at_service');

        return $km === null ? null : (int) $km;
    }

    public static function textoKm(int $km, int $ultimo): string
    {
        return 'O km informado ('.number_format($km, 0, ',', '.').') é menor que o da última visita ('.number_format($ultimo, 0, ',', '.').'). Confira o painel.';
    }

    /**
     * Placa antiga e placa Mercosul são o mesmo carro: na troca, só o 5º caractere vira letra (0=A … 9=J).
     *
     * @return ?int o veículo ativo que já tem a placa no outro padrão
     */
    public function mesmoCarroNoOutroPadrao(int $businessId, string $placa, ?int $exceto = null): ?int
    {
        $placa = PlacaVeiculo::normalizar($placa);
        if (preg_match('/^[A-Z]{3}\d([A-J]|\d)\d{2}$/', $placa) !== 1) {
            return null;
        }
        $quinto = $placa[4];
        $placa[4] = ctype_digit($quinto) ? chr(65 + (int) $quinto) : (string) (ord($quinto) - 65);

        return PlacaVeiculo::veiculoAtivoCom($businessId, $placa, $exceto);
    }

    private static function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
