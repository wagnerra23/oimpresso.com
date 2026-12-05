<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Saude;

use Modules\NucleoPaciente\Contracts\LeitorDeReceita;
use Modules\NucleoPaciente\Entities\DocumentoDeSaude;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\Remedio;

/**
 * "Meus remédios" da própria pessoa (US-ASSOC-041 · ADR 0487 itens 1 e 3 · UC-AMB-42 e 43).
 *
 * Só a lista, para levar ao médico: o app não diz se a dose está certa, não avisa sobre interação e
 * não interpreta. A lista fica no núcleo (np_remedios), separada da lista da clínica.
 *
 * Receita pela foto: só com `nucleopaciente.saude.receita_pela_foto` ligada (DESLIGADA por padrão até a
 * consultoria regulatória confirmar — ADR 0487 item 3). Cada item lido volta para a pessoa conferir e
 * só entra o que ela confirmou, marcado `receita` e ligado à foto.
 */
class RemediosDoApp
{
    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'nome' => ['required', 'string', 'max:120'],
            'como_toma' => ['nullable', 'string', 'max:160'],
        ];
    }

    public function leituraLigada(): bool
    {
        return (bool) config('nucleopaciente.saude.receita_pela_foto', false);
    }

    /** @return list<array{id: int, nome: string, como_toma: ?string, lido_da_foto: bool, desde: string}> */
    public function lista(Paciente $paciente): array
    {
        return Remedio::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business e pelo paciente do token.
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->orderBy('nome')
            ->get()
            ->map(fn (Remedio $r) => [
                'id' => (int) $r->id,
                'nome' => $r->nome,
                'como_toma' => $r->como_toma,
                'lido_da_foto' => $r->origem === Remedio::RECEITA,
                'desde' => $r->created_at->toDateString(),
            ])
            ->all();
    }

    public function incluir(Paciente $paciente, string $nome, ?string $comoToma, string $origem = Remedio::DIGITADO, ?DocumentoDeSaude $receita = null): Remedio
    {
        return Remedio::withoutGlobalScopes() // SUPERADMIN: grava na empresa do PRÓPRIO paciente (rota pública, sem sessão).
            ->create([
                'business_id' => (int) $paciente->business_id,
                'paciente_id' => (int) $paciente->id,
                'nome' => trim($nome),
                'como_toma' => $comoToma !== null && trim($comoToma) !== '' ? trim($comoToma) : null,
                'origem' => $origem,
                'documento_id' => $receita?->id,
            ]);
    }

    /**
     * O que o leitor configurado transcreveu da foto, para a pessoa conferir. Sem leitor, lista vazia:
     * a conferência abre e a pessoa escreve olhando a foto. Nada entra na lista aqui.
     *
     * @return list<array{nome: string, como_toma: ?string}>
     */
    public function ler(DocumentoDeSaude $receita, DocumentosDeSaude $documentos): array
    {
        $classe = config('nucleopaciente.saude.leitor_receita');
        $leitor = is_string($classe) && class_exists($classe) ? app($classe) : null;
        if (! $leitor instanceof LeitorDeReceita) {
            return [];
        }
        $c = $documentos->conteudo($receita);
        if ($c === null) {
            return [];
        }

        $out = [];
        foreach ($leitor->ler($c['bytes'], $c['mime']) as $item) {
            $nome = trim((string) ($item['nome'] ?? ''));
            if ($nome !== '') {
                $out[] = ['nome' => mb_substr($nome, 0, 120), 'como_toma' => isset($item['como_toma']) ? mb_substr(trim((string) $item['como_toma']), 0, 160) : null];
            }
        }

        return $out;
    }

    /**
     * Grava SÓ os itens que a pessoa conferiu, marcados como lidos da foto e ligados à receita.
     *
     * @param  list<array{nome: string, como_toma?: ?string}>  $conferidos
     */
    public function incluirConferidos(Paciente $paciente, DocumentoDeSaude $receita, array $conferidos): int
    {
        $n = 0;
        foreach ($conferidos as $item) {
            $this->incluir($paciente, (string) $item['nome'], isset($item['como_toma']) ? (string) $item['como_toma'] : null, Remedio::RECEITA, $receita);
            $n++;
        }

        return $n;
    }
}
