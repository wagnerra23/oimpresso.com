<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use App\Contracts\Motor\ArtefatoDaConversa;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Trabalho;

/**
 * O que a Jana monta pela conversa vira artefato (UC-JUNICA-66): um trabalho já feito, de tipo próprio,
 * com o resultado no mesmo formato da tarefa longa (frase e tabelas). Assim Novo, Corrigir, Versões e
 * Pedir uma mudança valem sem tabela nova. A tabela markdown da resposta vira tabela; o resto, a frase.
 *
 * Entra só o pedido de montar (protótipo: "faça um relatório" → arquivo); orçamento fica no módulo dele
 * (decisão [W] 2026-12-17). A mesma mensagem não vira dois artefatos: a chave é a da mensagem.
 */
final class ArtefatoDaConversaDoMotor implements ArtefatoDaConversa
{
    private const VERBO = '/\b(fa[çz]\w*|mont\w*|prepar\w*|escrev\w*|redi[gj]\w*|elabor\w*|ger(e|a|ar)|cri(e|a|ar))\b.{0,60}\b(relat[óo]rios?|listas?|documentos?|textos?|tabelas?|planilhas?|resumos?|cartas?|comunicados?)\b/iu';

    public function guardar(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta): ?int
    {
        if ($businessId <= 0 || $mensagemId <= 0 || ! self::ehPedidoDeMontar($pedido)) {
            return null;
        }
        $relatorio = self::doTexto($resposta);
        if ($relatorio === null) {
            return null;
        }
        $chave = 'artefato:mensagem:'.$mensagemId;
        $existente = Trabalho::query()->where('business_id', $businessId)->where('chave', $chave)->first();
        if ($existente !== null) {
            return (int) $existente->id;
        }
        $titulo = self::titulo($pedido);
        if ($relatorio['frase'] === '') {
            $relatorio['frase'] = $titulo;
        }

        return (int) Trabalho::query()->create([
            'business_id'  => $businessId,
            'user_id'      => $userId > 0 ? $userId : null,
            'chave'        => $chave,
            'origem'       => Trabalho::ORIGEM_CONVERSA,
            'origem_id'    => $mensagemId,
            'tipo'         => ArtefatosDoDono::TIPO_CONVERSA,
            'titulo'       => $titulo,
            'pedido'       => mb_substr(trim($pedido), 0, 1000),
            'estado'       => Trabalho::FEITO,
            'proxima_acao' => '',
            'passos'       => [],
            'dados'        => ['relatorio' => $relatorio, 'mensagem_id' => $mensagemId],
            'concluido_em' => CarbonImmutable::now(),
        ])->id;
    }

    public static function ehPedidoDeMontar(string $pedido): bool
    {
        return preg_match('/or[çc]ament/iu', $pedido) !== 1 && preg_match(self::VERBO, $pedido) === 1;
    }

    /**
     * A resposta em markdown no formato do artefato: tabelas GFM viram tabelas; o resto, a frase.
     *
     * @return array<string, mixed>|null
     */
    public static function doTexto(string $resposta): ?array
    {
        $linhas = preg_split('/\R/u', trim($resposta)) ?: [];
        $texto = [];
        $tabelas = [];
        for ($i = 0, $n = count($linhas); $i < $n; $i++) {
            $l = trim($linhas[$i]);
            if (str_starts_with($l, '|') && preg_match('/^\|?\s*:?-{3,}/', trim($linhas[$i + 1] ?? '')) === 1) {
                $tabela = ['titulo' => '', 'colunas' => self::celulas($l), 'linhas' => []];
                for ($i += 2; $i < $n && str_starts_with(trim($linhas[$i]), '|'); $i++) {
                    $tabela['linhas'][] = array_slice(array_pad(self::celulas(trim($linhas[$i])), count($tabela['colunas']), ''), 0, count($tabela['colunas']));
                }
                $i--;
                $tabelas[] = $tabela;

                continue;
            }
            $texto[] = trim(str_replace('**', '', preg_replace('/^#{1,6}\s+/u', '', $l) ?? $l));
        }
        $frase = trim(preg_replace("/\n{3,}/u", "\n\n", implode("\n", $texto)) ?? '');
        if ($frase === '' && $tabelas === []) {
            return null;
        }

        return [
            'frase'        => mb_substr($frase, 0, ArtefatosDoDono::MAX_TEXTO),
            'tabelas'      => $tabelas,
            'origens'      => [],
            'numeros'      => [],
            'redigido_por' => 'conversa',
            'barrado'      => false,
            'parcial'      => false,
            'propostas'    => null,
        ];
    }

    /** @return list<string> */
    private static function celulas(string $linha): array
    {
        $partes = explode('|', trim($linha, " \t|"));

        return array_map(static fn (string $c): string => mb_substr(trim(str_replace('**', '', $c)), 0, ArtefatosDoDono::MAX_CELULA), $partes);
    }

    private static function titulo(string $pedido): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $pedido) ?? '');
        $t = mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1);

        return mb_strlen($t) > 120 ? rtrim(mb_substr($t, 0, 117)).'…' : rtrim($t, '.?!');
    }
}
