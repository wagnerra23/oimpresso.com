<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Captacao\Entities\Exigencia;
use Modules\Captacao\Entities\Projeto;

/**
 * "Gerar pelo modelo" (ADR 0470 · canvas CaptAnexar): a declaração de que a organização não incorre
 * nas vedações do art. 39 da Lei 13.019/2014 (MROSC), preenchida com os dados da associação da
 * empresa (cada associação é uma empresa — ADR 0470 D0) ou, sem ficha, com o proponente do projeto.
 * Sai em PDF para conferir e assinar; anexada à exigência, ela fica atendida.
 *
 * O texto resume os incisos do art. 39 em linguagem simples — quem assina confere antes.
 */
final class DeclaracaoArt39
{
    public function __construct(private GestaoDoProjeto $gestao) {}

    /** @return array{nome: string, cnpj: ?string, cidade: ?string, uf: ?string, presidente: ?string, projeto: string} */
    public function dados(Projeto $p): array
    {
        $ficha = Schema::hasTable('assoc_associacoes')
            // Dono é o Associacoes: lido pelo Model dele (D5 · ADR 0485), linha crua como antes
            // (diretoria em JSON), na empresa do projeto e não na da sessão.
            ? Associacao::withoutGlobalScopes() // SUPERADMIN: empresa do projeto, explícita (Tier 0).
                ->where('business_id', (int) $p->business_id)->orderBy('id')->toBase()->first()
            : null;
        $presidente = null;
        if ($ficha !== null && isset($ficha->diretoria) && $ficha->diretoria) {
            foreach ((array) json_decode((string) $ficha->diretoria, true) as $m) {
                if (str_starts_with(mb_strtolower((string) ($m['cargo'] ?? '')), 'presid')) {
                    $presidente = (string) ($m['nome'] ?? '') ?: null;
                }
            }
        }

        return [
            'nome' => (string) ($ficha->nome ?? $p->proponente_nome),
            'cnpj' => $ficha->cnpj ?? $p->proponente_cnpj,
            'cidade' => $ficha->cidade ?? null,
            'uf' => isset($ficha->uf) ? (string) $ficha->uf : null,
            'presidente' => $presidente,
            'projeto' => (string) $p->titulo,
        ];
    }

    public function pdf(Projeto $p): string
    {
        return Pdf::loadHTML($this->html($this->dados($p)))->setPaper('a4', 'portrait')->output();
    }

    /** Gera a declaração e anexa à exigência (que fica atendida). */
    public function anexar(Projeto $p, Exigencia $x): Exigencia
    {
        $tmp = tempnam(sys_get_temp_dir(), 'art39');
        file_put_contents($tmp, $this->pdf($p));
        try {
            return $this->gestao->anexar($x, new UploadedFile($tmp, 'declaracao-art39-projeto-'.$p->id.'.pdf', 'application/pdf', null, true));
        } finally {
            @unlink($tmp);
        }
    }

    /** @param array{nome: string, cnpj: ?string, cidade: ?string, uf: ?string, presidente: ?string, projeto: string} $d */
    public function html(array $d): string
    {
        $e = static fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $local = trim(($d['cidade'] ?? '').($d['uf'] ? '/'.$d['uf'] : ''));
        $hoje = now()->format('d/m/Y');
        $incisos = [
            'está regularmente constituída e, se estrangeira, autorizada a funcionar no Brasil;',
            'não está omissa no dever de prestar contas de parceria anterior;',
            'não tem como dirigente membro de Poder ou do Ministério Público, nem dirigente de órgão ou entidade da administração pública da mesma esfera, nem cônjuge ou parente deles até o segundo grau;',
            'não teve contas rejeitadas pela administração pública nos últimos cinco anos, ou, se teve, a irregularidade foi sanada, os débitos quitados ou a decisão reconsiderada;',
            'não está punida com suspensão de participação em licitação, impedimento de contratar, declaração de inidoneidade ou as sanções da própria Lei 13.019/2014, pelo prazo da pena;',
            'não teve contas de parceria julgadas irregulares ou rejeitadas por Tribunal ou Conselho de Contas, em decisão irrecorrível, nos últimos oito anos;',
            'não tem entre seus dirigentes pessoa com contas julgadas irregulares por Tribunal de Contas, inabilitada para cargo em comissão ou função de confiança, ou condenada por improbidade administrativa, nos prazos da lei.',
        ];
        $lista = '';
        foreach ($incisos as $i => $t) {
            $lista .= '<li><b>'.['I', 'II', 'III', 'IV', 'V', 'VI', 'VII'][$i].'</b> — '.$e($t).'</li>';
        }

        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>Declaração do art. 39 da Lei 13.019/2014</title>'
            .'<style>@page{margin:24mm 22mm}body{font-family:"DejaVu Sans",sans-serif;font-size:11pt;line-height:1.55;color:#1d1b22}'
            .'h1{font-size:13pt;text-align:center;margin:0 0 14px;text-transform:uppercase}p{text-align:justify;margin:0 0 10px}'
            .'ol{list-style:none;padding:0;margin:0 0 12px}li{margin:0 0 6px;text-align:justify}'
            .'.ass{margin-top:30mm;text-align:center}.ass div{display:inline-block;width:70%;border-top:1px solid #333;padding-top:4px}'
            .'.rodape{position:fixed;bottom:-12mm;left:0;right:0;font-size:7.5pt;color:#666}</style></head><body>'
            .'<h1>Declaração de não incidência nas vedações do art. 39 da Lei nº 13.019/2014</h1>'
            .'<p>A <b>'.$e($d['nome']).'</b>'.($d['cnpj'] ? ', inscrita no CNPJ sob o nº '.$e($d['cnpj']) : '').($local !== '' ? ', com sede em '.$e($local) : '')
            .', por seu representante legal abaixo assinado, para fins de participação no projeto <b>'.$e($d['projeto']).'</b>, declara, sob as penas da lei, que:</p>'
            .'<ol>'.$lista.'</ol>'
            .'<p>Declara, ainda, que comunicará à administração pública qualquer fato superveniente que altere esta declaração.</p>'
            .'<p>'.($local !== '' ? $e($local).', ' : '').$hoje.'.</p>'
            .'<div class="ass"><div>'.($d['presidente'] ? $e($d['presidente']).'<br>' : '').'Representante legal</div></div>'
            .'<div class="rodape">Gerada pelo oimpresso a partir dos dados da associação · confira antes de assinar</div>'
            .'</body></html>';
    }
}