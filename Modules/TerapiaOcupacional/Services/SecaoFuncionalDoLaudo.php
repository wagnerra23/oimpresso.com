<?php

namespace Modules\TerapiaOcupacional\Services;

use Modules\TerapiaOcupacional\Entities\Aplicacao;
use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;

/**
 * Seção funcional do laudo conjunto pré-preenchida pela TO (US-TO-003 · ADR 0461 D5).
 *
 * É o PONTO DE INTEGRAÇÃO com o laudo biopsicossocial do Modules/ServicoSocial: o `resumo()` tem a forma do
 * contrato `Modules\ServicoSocial\Contracts\FonteDaSecao` (título, referência e itens rótulo/valor), mais os
 * domínios com a série histórica e os códigos CIF. O ServicoSocial lê por aqui (o Model deste módulo é o
 * dono dos dados); nunca pela tabela `to_aplicacoes`. Enquanto o ServicoSocial não estiver no main, a TO vê
 * a mesma prévia no prontuário (US-TO-011 liga a fonte quando ele entrar).
 *
 * Evidência, não conclusão: nenhum qualificador CIF, grau ou cálculo de deficiência sai daqui.
 */
class SecaoFuncionalDoLaudo
{
    public const AVISO = 'Evidência funcional da terapia ocupacional para a equipe. Não qualifica a CIF, não calcula a deficiência e não é o IFBr-M: a conclusão é da equipe e a certificação, do órgão competente.';

    /**
     * Resumo para a seção, ou null quando o paciente não tem aplicação nesta empresa.
     *
     * @return array{titulo: string, referencia: string, itens: list<array{rotulo: string, valor: string}>, dominios: list<array<string, mixed>>, aviso: string}|null
     */
    public function resumo(int $businessId, int $pacienteId): ?array
    {
        // business_id explícito além do HasBusinessScope: quem chama pode ser outro módulo (Tier 0 · ADR 0093).
        $aplicacoes = Aplicacao::query()->where('business_id', $businessId)->where('paciente_id', $pacienteId)
            ->orderBy('aplicado_em')->orderBy('id')->get();
        if ($aplicacoes->isEmpty()) {
            return null;
        }
        $dominios = MapaCif::dominios($aplicacoes->map(fn (Aplicacao $a) => $a->paraMapa())->values()->all());

        return [
            'titulo' => 'Avaliação funcional da terapia ocupacional',
            'referencia' => 'to_aplicacoes#'.$aplicacoes->pluck('id')->implode(','),
            'itens' => self::itens($dominios),
            'dominios' => $dominios,
            'aviso' => self::AVISO,
        ];
    }

    /**
     * Texto rótulo/valor da seção: por domínio, a série de cada instrumento em ordem de data e os códigos CIF.
     *
     * @param  list<array<string, mixed>>  $dominios
     * @return list<array{rotulo: string, valor: string}>
     */
    public static function itens(array $dominios): array
    {
        $itens = [];
        foreach ($dominios as $d) {
            if ($d['serie'] === []) {
                $itens[] = ['rotulo' => $d['rotulo'], 'valor' => 'sem aplicação que cubra este domínio'];

                continue;
            }
            $porInstrumento = [];
            foreach ($d['serie'] as $p) {
                $porInstrumento[$p['instrumento'].' '.$p['recorte']][] = $p;
            }
            foreach ($porInstrumento as $pontos) {
                $primeiro = $pontos[0];
                $rotulo = $d['rotulo'].' · '.CatalogoFuncional::rotulo($primeiro['instrumento']).($primeiro['recorte'] !== 'total' ? ' '.$primeiro['recorte'] : '');
                $valores = array_map(
                    static fn (array $p) => sprintf('%s: %d (%d a %d)', date('d/m/Y', (int) strtotime($p['data'])), $p['soma'], $p['minimo'], $p['maximo']),
                    $pontos,
                );
                $direcao = $primeiro['maior_e_pior'] ? 'maior = mais dificuldade' : 'maior = mais independência';
                $itens[] = ['rotulo' => $rotulo, 'valor' => implode(' → ', $valores)." ({$direcao})"];
            }
            $codigos = array_map(static fn (array $c) => $c['codigo'].' '.$c['titulo'], $d['cif']);
            $itens[] = ['rotulo' => $d['rotulo'].' · CIF', 'valor' => implode('; ', $codigos)];
        }

        return $itens;
    }
}