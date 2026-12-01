<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Program;
use Modules\Fisio\Entities\ProgramItem;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Services\Laudo\ApoioFisioterapia;

/**
 * Monta o laudo de evolução fisioterapêutica (Lote 2; protótipo `Laudo.dc.html`).
 *
 * É um documento DIFERENTE do prontuário exportado (ProntuarioExportacao): o prontuário é a
 * história inteira, para a guarda; o laudo é uma síntese de uma página para quem encaminhou
 * (médico, convênio). Nada aqui é escrito na hora: tudo sai de registro ASSINADO, questionário
 * respondido e programa da empresa da sessão. O sistema não interpreta medida nem escreve
 * prognóstico — o diagnóstico e o plano são os da última avaliação assinada pelo profissional.
 *
 * O acompanhamento em casa (dor do check-in e adesão ao programa dos últimos 30 dias) vem do
 * mesmo cálculo do apoio ao laudo biopsicossocial (ApoioFisioterapia): mesmas janelas, mesmo
 * mínimo de registros; sem dado suficiente o número não sai, sai o aviso.
 *
 * O destinatário (médico ou convênio) é digitado na hora de baixar, só vai para o PDF e não vai
 * para o log de auditoria.
 *
 * Escopo: Record, Questionnaire, Program e ProgramItem têm escopo por empresa (HasBusinessScope);
 * o `business_id` explícito é a segunda camada (ADR 0093).
 */
class LaudoEvolucao
{
    public function __construct(
        private readonly IdentidadeClinica $identidade,
        private readonly ApoioFisioterapia $apoio,
    ) {}

    private const DATA = 'd/m/Y';

    /** @return array<string, mixed> */
    public function montar(Patient $paciente, int $businessId, ?int $userId, ?string $destinatario = null): array
    {
        $paciente->loadMissing('contact:id,name');
        $registros = Record::query()->where('business_id', $businessId)->where('patient_id', $paciente->id)
            ->whereNotNull('signed_at')->orderBy('signed_at')->orderBy('id')->get();
        $avaliacao = $registros->where('kind', Record::KIND_AVALIACAO)->last();
        $evolucao = $registros->where('kind', Record::KIND_EVOLUCAO)->last();

        return [
            'empresa' => (string) DB::table('business')->where('id', $businessId)->value('name'),
            'clinica' => $this->identidade->montar($businessId),
            'emitido_em' => now()->format(self::DATA),
            'paciente' => $paciente->contact?->name,
            'destinatario' => $destinatario !== null && trim($destinatario) !== '' ? trim($destinatario) : null,
            'periodo' => $registros->isEmpty() ? null : $registros->first()->signed_at->format(self::DATA).' a '.now()->format(self::DATA),
            'contagem' => [
                'avaliacoes' => $registros->where('kind', Record::KIND_AVALIACAO)->count(),
                'evolucoes' => $registros->where('kind', Record::KIND_EVOLUCAO)->count(),
                'telemonitoramentos' => $registros->where('kind', Record::KIND_TELEMONITORAMENTO)->count(),
            ],
            'diagnostico' => $this->campo($avaliacao, 'diagnostico_cinesiologico'),
            'objetivos' => $this->campo($avaliacao, 'objetivos'),
            'plano' => $this->campo($avaliacao, 'plano_tratamento'),
            'conduta' => $this->campo($evolucao, 'conduta'),
            'medidas' => $this->medidas($paciente, $businessId),
            'exercicios' => $this->exercicios($paciente, $businessId),
            'acompanhamento' => $this->acompanhamento($paciente, $businessId),
            'emitido_por' => $this->profissional($userId),
            'crefito' => $registros->where('signed_by', $userId)->whereNotNull('signed_crefito')->last()?->signed_crefito,
        ];
    }

    private function campo(?Record $r, string $chave): ?string
    {
        $v = $r ? ((array) $r->body)[$chave] ?? null : null;

        return is_array($v) ? implode('; ', array_map('strval', $v)) : ($v === null || $v === '' ? null : (string) $v);
    }

    /** @return list<array{instrumento: string, primeira: ?string, primeira_em: string, atual: ?string, atual_em: string}> */
    private function medidas(Patient $paciente, int $biz): array
    {
        return Questionnaire::query()->where('business_id', $biz)->where('patient_id', $paciente->id)
            ->orderBy('answered_at')->orderBy('id')->get()->groupBy('instrument')
            ->map(fn ($lista, $instrumento) => [
                'instrumento' => strtoupper((string) $instrumento),
                'primeira' => $lista->first()->score, 'primeira_em' => $lista->first()->answered_at->format(self::DATA),
                'atual' => $lista->last()->score, 'atual_em' => $lista->last()->answered_at->format(self::DATA),
            ])->values()->all();
    }

    /**
     * Dor referida no check-in e adesão ao programa, últimos 30 dias (ApoioFisioterapia).
     *
     * @return array{dor: ?array<string, mixed>, adesao: ?array<string, mixed>, avisos: list<string>}
     */
    private function acompanhamento(Patient $paciente, int $biz): array
    {
        $apoio = $this->apoio->montar($paciente, $biz, DiaLocal::de(now()));
        $dor = null;
        foreach ($apoio['janelas'] as $janela) {
            if ($janela['dias'] === 30 && $janela['media'] !== null) {
                $dor = $janela + ['periodo' => $this->periodo((string) $janela['de'], (string) $janela['ate'])];
            }
        }
        $adesao = $apoio['adesao'] === null ? null
            : $apoio['adesao'] + ['periodo' => $this->periodo((string) $apoio['adesao']['de'], (string) $apoio['adesao']['ate'])];

        $avisos = [];
        if ($dor === null) {
            $avisos[] = 'Dor no check-in dos últimos 30 dias: menos de '.ApoioFisioterapia::MINIMO_REGISTROS_DOR.' registros, não calculada.';
        }
        if ($adesao === null) {
            $avisos[] = 'Adesão: sem programa ativo, não calculada.';
        }

        return ['dor' => $dor, 'adesao' => $adesao, 'avisos' => $avisos];
    }

    private function periodo(string $de, string $ate): string
    {
        return DiaLocal::parse($de)->format(self::DATA).' a '.DiaLocal::parse($ate)->format(self::DATA);
    }

    /** @return list<string> exercícios do programa ativo, na ordem */
    private function exercicios(Patient $paciente, int $biz): array
    {
        $programa = Program::query()->where('business_id', $biz)->where('patient_id', $paciente->id)
            ->where('status', Program::STATUS_ATIVO)->latest('id')->first();
        if (! $programa) {
            return [];
        }

        return ProgramItem::query()->where('business_id', $biz)->where('program_id', $programa->id)->orderBy('position')
            ->with('exercise:id,name')->get()->map(fn (ProgramItem $i) => (string) $i->exercise?->name)->filter()->values()->all();
    }

    private function profissional(?int $userId): ?string
    {
        $u = $userId ? DB::table('users')->where('id', $userId)->first(['first_name', 'last_name']) : null;

        return $u ? trim($u->first_name.' '.$u->last_name) : null;
    }
}
