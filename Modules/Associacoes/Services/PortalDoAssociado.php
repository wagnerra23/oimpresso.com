<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associada;
use Modules\Direitos\Services\GuiaDireitos;
use Modules\Fisio\Entities\Patient;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Secao;

/**
 * O que o associado vê na área dele depois do PIN, além de "Meus dados" e das autorizações
 * (C2 · US-ASSOC-027). Lê só o que já existe; nenhuma tabela nova de laudo, direito ou documento:
 *
 *  - carteirinha digital com QR conferível ({@see CarteirinhaConferivel});
 *  - laudo da equipe: a situação do laudo biopsicossocial conjunto do ServicoSocial (dono) e quais
 *    profissões já assinaram a sua parte. NUNCA o texto de seção, a conclusão, `dados_modulo` nem
 *    qualquer nota privada de profissão (registro do psicólogo, sigiloso do serviço social) — a
 *    seção só diz "assinada" ou "em andamento";
 *  - guia de direitos do Modules/Direitos (`GuiaDireitos`, o mesmo do site) e as leis da cidade;
 *  - documentos que ele leva para o pedido da carteirinha ({@see DossieDoPaciente::documentos()}).
 *
 * O laudo é achado pelo contato: associada.contact_id → paciente do Fisio (dono do paciente) na
 * MESMA empresa → laudo do ServicoSocial nessa empresa. O business vem do token (ADR 0093).
 */
final class PortalDoAssociado
{
    public function __construct(
        private readonly CarteirinhaConferivel $carteirinhas,
        private readonly BibliotecaDeLeis $leis,
    ) {}

    /**
     * @return array{numero: string, nome: string, associacao: string, situacao: string, desde: string|null, codigo: string, conferir_url: string, qr_png: string|null}
     */
    public function carteirinhaDigital(Associada $associada, ?string $nome, ?string $associacao): array
    {
        $url = $this->carteirinhas->url($associada);

        return [
            'numero' => CarteirinhaConferivel::numero($associada),
            'nome' => (string) $nome,
            'associacao' => (string) $associacao,
            'situacao' => (string) $associada->situacao,
            'desde' => $associada->entrou_em?->toDateString(),
            'codigo' => $this->carteirinhas->codigo($associada),
            'conferir_url' => $url,
            'qr_png' => $this->carteirinhas->qrPng($url),
        ];
    }

    /**
     * Situação do laudo conjunto da equipe, sem conteúdo clínico. Null sem paciente, sem laudo ou
     * sem os módulos donos instalados.
     *
     * @return array{situacao: string, rotulo: string, concluido_em: string|null, profissoes: list<array{rotulo: string, assinada: bool}>}|null
     */
    public function laudoDaEquipe(int $businessId, int $contactId): ?array
    {
        if (! class_exists(Patient::class) || ! class_exists(Laudo::class) || ! class_exists(Secao::class) || ! Schema::hasTable('ss_laudos')) {
            return null;
        }

        $pacientes = Patient::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa do token explícita.
            ->where('business_id', $businessId)
            ->where('contact_id', $contactId)
            ->whereNull('blocked_at')
            ->pluck('id')->map(static fn ($id) => (int) $id)->all();
        if ($pacientes === []) {
            return null;
        }

        $l = Laudo::withoutGlobalScopes() // SUPERADMIN: idem — só os laudos dos pacientes deste contato, nesta empresa.
            ->where('business_id', $businessId)
            ->whereIn('paciente_id', $pacientes)
            ->orderByDesc('id')
            ->first(['id', 'concluido_em']);
        if ($l === null) {
            return null;
        }

        // Só a profissão e se assinou: texto, dados_modulo e hash nunca saem daqui.
        $secoes = Secao::withoutGlobalScopes() // SUPERADMIN: idem.
            ->where('business_id', $businessId)
            ->where('laudo_id', (int) $l->id)
            ->orderBy('id')
            ->get(['profissao', 'assinada_em']);

        $todasAssinadas = $secoes->isNotEmpty() && $secoes->every(static fn ($s) => $s->assinada_em !== null);
        $situacao = $l->concluido_em !== null ? 'concluido' : ($todasAssinadas ? 'em_conclusao' : 'em_secoes');
        $rotulos = ['em_secoes' => 'A equipe está escrevendo', 'em_conclusao' => 'A equipe está fechando a conclusão', 'concluido' => 'Laudo concluído pela equipe'];

        return [
            'situacao' => $situacao,
            'rotulo' => $rotulos[$situacao],
            'concluido_em' => $l->concluido_em !== null ? substr((string) $l->concluido_em, 0, 10) : null,
            'profissoes' => $secoes->map(static fn ($s) => [
                'rotulo' => (string) (config('servicosocial.secoes.'.$s->profissao.'.rotulo') ?? ucfirst(str_replace('_', ' ', (string) $s->profissao))),
                'assinada' => $s->assinada_em !== null,
            ])->values()->all(),
        ];
    }

    /**
     * Guia de direitos (Modules/Direitos) e as leis que valem na cidade dele. Conteúdo informativo,
     * sem promessa de resultado.
     *
     * @return array{guia: list<array{chave: string, titulo: string, resumo: string, pontos: list<string>, cuidado: string|null}>, leis: list<array{nivel: string, numero: string, titulo: string}>}
     */
    public function direitos(int $businessId, string $cidade, ?string $uf): array
    {
        $guia = [];
        if (class_exists(GuiaDireitos::class)) {
            foreach (GuiaDireitos::secoes() as $s) {
                $guia[] = [
                    'chave' => $s['chave'],
                    'titulo' => $s['titulo'],
                    'resumo' => $s['resumo'],
                    'pontos' => array_values($s['pontos']),
                    'cuidado' => $s['cuidado'],
                ];
            }
        }

        $leis = [];
        foreach (DossieDoPaciente::direitos($this->leis->daAssociacao(BibliotecaDeLeis::empresaCentral() ?? $businessId, $cidade, $uf)) as $lei) {
            $leis[] = ['nivel' => (string) $lei['nivel'], 'numero' => (string) ($lei['numero'] ?? ''), 'titulo' => (string) ($lei['titulo'] ?? '')];
        }

        return ['guia' => $guia, 'leis' => $leis];
    }

    /** @return list<array{chave: string, titulo: string, entregue: bool}> */
    public function documentos(?int $etapaDaCarteirinha): array
    {
        return DossieDoPaciente::documentos($etapaDaCarteirinha);
    }
}
