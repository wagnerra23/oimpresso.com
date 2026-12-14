<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Saude;

use Illuminate\Support\Carbon;
use Modules\NucleoPaciente\Entities\DocumentoDeSaude;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\Remedio;
use Modules\NucleoPaciente\Services\Portal\AgendaDoApp;

/**
 * Relatório para a consulta e Linha do tempo (US-ASSOC-043 · UC-AMB-45 e 47).
 *
 * Só contagens do que a pessoa registrou: dias com registro, dias de crise, dor média, dias com dor 7
 * ou mais, dias com ajuda, documentos guardados e remédios na lista. Nada de "melhorou" ou "piorou",
 * nada de tendência nem cor (ADR 0450). A linha do tempo junta, em ordem de data, só o que é dela:
 * diário, crises, documentos e as consultas das agendas do app.
 */
class RelatorioDoApp
{
    public const PERIODOS = [30, 90];

    /** Dor a partir da qual o dia conta como "dor 7 ou mais" (contagem, não alerta). */
    public const DOR_ALTA = 7;

    public function __construct(private readonly FontesDeSaude $fontes) {}

    /**
     * @return array{dias: int, de: string, ate: string, dias_com_registro: int, dias_de_crise: int, dor_media: ?float, dias_dor_alta: int, dias_com_ajuda: ?int, documentos: int, remedios: int}
     */
    public function contagens(Paciente $paciente, int $dias): array
    {
        $ate = Carbon::today();
        $de = $ate->copy()->subDays($dias - 1);
        $diario = $this->fontes->diario($paciente, $de, $ate);
        $dores = array_values(array_filter(array_column($diario, 'dor'), fn ($d) => $d !== null));
        $comAjuda = array_values(array_filter(array_column($diario, 'ajuda'), fn ($a) => $a !== null));

        return [
            'dias' => $dias,
            'de' => $de->toDateString(),
            'ate' => $ate->toDateString(),
            'dias_com_registro' => count($diario),
            'dias_de_crise' => count(array_filter($diario, fn ($d) => $d['crise'])),
            'dor_media' => $dores === [] ? null : round(array_sum($dores) / count($dores), 1),
            'dias_dor_alta' => count(array_filter($dores, fn ($d) => $d >= self::DOR_ALTA)),
            // null = nenhuma fonte do diário pergunta se precisou de ajuda; a tela diz "não perguntado".
            'dias_com_ajuda' => $comAjuda === [] ? null : count(array_filter($comAjuda)),
            'documentos' => DocumentoDeSaude::withoutGlobalScopes() // SUPERADMIN: rota pública; business e paciente do token.
                ->where('business_id', (int) $paciente->business_id)->where('paciente_id', (int) $paciente->id)
                ->whereDate('created_at', '>=', $de->toDateString())->count(),
            'remedios' => Remedio::withoutGlobalScopes() // SUPERADMIN: rota pública; business e paciente do token.
                ->where('business_id', (int) $paciente->business_id)->where('paciente_id', (int) $paciente->id)->count(),
        ];
    }

    /**
     * Tudo o que é da pessoa, do mais recente para o mais antigo. Diário dos últimos 90 dias.
     *
     * @return list<array{data: string, tipo: string, titulo: string, detalhe: ?string}>
     */
    public function linhaDoTempo(Paciente $paciente, string $token): array
    {
        $itens = [];
        foreach ($this->fontes->diario($paciente, Carbon::today()->subDays(89), Carbon::today()) as $d) {
            $itens[] = [
                'data' => $d['data'],
                'tipo' => $d['crise'] ? 'crise' : 'diario',
                'titulo' => $d['crise'] ? 'Dia de crise' : 'Diário',
                'detalhe' => $d['dor'] !== null ? 'Dor '.$d['dor'].' de 10' : null,
            ];
        }
        $docs = DocumentoDeSaude::withoutGlobalScopes() // SUPERADMIN: rota pública; business e paciente do token.
            ->where('business_id', (int) $paciente->business_id)->where('paciente_id', (int) $paciente->id)->get();
        foreach ($docs as $doc) {
            $itens[] = [
                'data' => $doc->created_at->toDateString(),
                'tipo' => 'documento',
                'titulo' => (DocumentoDeSaude::TIPOS[$doc->tipo] ?? 'Documento').($doc->anterior_id !== null ? ' (foto nova)' : ''),
                'detalhe' => null,
            ];
        }
        foreach (app(AgendaDoApp::class)->proximas($paciente, $token) as $c) {
            $itens[] = [
                'data' => substr((string) $c['inicio'], 0, 10),
                'tipo' => 'consulta',
                'titulo' => (string) $c['titulo'],
                'detalhe' => $c['profissional'] ?? null,
            ];
        }
        usort($itens, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $itens;
    }
}
