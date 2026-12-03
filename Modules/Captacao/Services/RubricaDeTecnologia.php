<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associada;
use Illuminate\Validation\ValidationException;
use Modules\Captacao\Contracts\TabelaDePrecosAprovada;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;

/**
 * Modo "pago pelo edital" (E1-08 · ADR 0478): a associação coloca o plano de tecnologia no
 * projeto que vai mandar a um edital, emenda ou chamamento, como rubrica do plano de trabalho.
 *
 *  - o valor vem SÓ da tabela aprovada ({@see TabelaDePrecosAprovada}) e do número de associados
 *    ativos da própria associação — nunca da tela. Plano sob consulta (acima da última faixa) não é
 *    orçado aqui;
 *  - uma rubrica de tecnologia por projeto (a que saiu da lista não conta);
 *  - a rubrica é marcada por `origem` + plano + meses (nunca pela descrição); o item comum do plano
 *    de trabalho não pode usar a descrição "Rubrica de tecnologia…";
 *  - a proposta em PDF RECALCULA pelo plano e meses gravados ({@see self::orcar()}) e diz de onde veio
 *    o preço. Se o valor gravado no item diverge, a proposta usa o recalculado e avisa.
 */
final class RubricaDeTecnologia
{
    public const PREFIXO = 'Rubrica de tecnologia';

    public const MENSAGEM_RESERVADO = "Use outro nome: 'Rubrica de tecnologia' é reservado para o plano da tabela aprovada.";

    /** Marca do item em `captacao_plano_itens.origem` — a rubrica é reconhecida por ela, nunca pela descrição. */
    public const ORIGEM = 'rubrica_tecnologia';

    /**
     * A descrição se passa pela rubrica? Compara a forma normalizada: NFKC, sem acento, sem
     * caracteres de largura zero, homóglifos cirílicos/gregos trocados pela letra latina e só as letras
     * ASCII que sobram — "Rúbrica  de tecnologia", "- Rubrica…", "1. Rubrica…", com aspas, NBSP,
     * zero-width, "а" cirílico, "օ" armênio, "ı" sem ponto, dígitos no lugar de letras (tecn0logia,
     * Rubr1ca) ou I/l trocados (tecnoIogia) também é recusada; e qualquer item comum que cite
     * "VivaFibro", também no esqueleto (V1vaFibro, VlvaFibro, V|vaFibro) — o plano só entra pela rubrica,
     * com o valor da tabela. "Rubrica de tecnologia" é prefixo reservado: até "Rubrica de tecnologia
     * assistiva" é recusada, com a mensagem {@see self::MENSAGEM_RESERVADO}.
     */
    public static function pareceRubrica(string $descricao): bool
    {
        $t = class_exists(\Normalizer::class) ? (string) (\Normalizer::normalize($descricao, \Normalizer::FORM_KC) ?: $descricao) : $descricao;
        $t = (string) preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00AD}]/u', '', $t);
        $t = class_exists(\Normalizer::class) ? (string) (\Normalizer::normalize($t, \Normalizer::FORM_D) ?: $t) : $t;
        $t = (string) preg_replace('/\p{Mn}+/u', '', $t);
        $t = mb_strtolower($t);
        // Homóglifos comuns (cirílico, grego, armênio, i sem ponto e dígitos/símbolos que parecem
        // letras) viram a letra latina.
        $t = strtr($t, self::HOMOGLIFOS);
        // Só letras ASCII: marcador, aspas, pontuação e espaço não disfarçam a rubrica.
        $t = (string) preg_replace('/[^a-z]+/', '', $t);
        // Esqueleto: "i" e "l" parecem a mesma letra (tecnoIogia, RUBRlCA) — comparam como uma só.
        $esqueleto = strtr($t, ['l' => 'i']);

        return str_contains($esqueleto, strtr('rubricadetecnologia', ['l' => 'i'])) || str_contains($esqueleto, strtr('vivafibro', ['l' => 'i']));
    }

    /** @var array<int|string, string> chaves numéricas ('0', '1'...) viram int no PHP */
    private const HOMOGLIFOS = [
        'а' => 'a', 'в' => 'b', 'с' => 'c', 'е' => 'e', 'ё' => 'e', 'һ' => 'h', 'і' => 'i', 'ј' => 'j', 'к' => 'k',
        'м' => 'm', 'н' => 'h', 'о' => 'o', 'р' => 'p', 'ѕ' => 's', 'т' => 't', 'у' => 'y', 'х' => 'x', 'ӏ' => 'l', 'ԁ' => 'd',
        'α' => 'a', 'β' => 'b', 'ε' => 'e', 'η' => 'n', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o', 'ρ' => 'p',
        'τ' => 't', 'υ' => 'u', 'χ' => 'x', 'γ' => 'y',
        'օ' => 'o', 'ı' => 'i', '0' => 'o', '1' => 'l', '3' => 'e', '4' => 'a', '5' => 's', '|' => 'l',
    ];

    public const MESES = [6, 12, 18, 24, 36];

    public function __construct(private readonly TabelaDePrecosAprovada $precos) {}

    /** Associados ativos da associação (a empresa do projeto). Sem o módulo: zero. */
    public function associadosAtivos(int $businessId): int
    {
        if (! class_exists(Associada::class) || ! Schema::hasTable('assoc_associadas')) {
            return 0;
        }

        // SUPERADMIN: empresa do projeto explícita no where; quem conta é o Model do dono (Associações).
        return Associada::withoutGlobalScopes()->where('business_id', $businessId)->where('situacao', 'ativa')->count();
    }

    /**
     * @return array{plano: string, rotulo: string, ativos: int, meses: int, mensal: float, total: float, descricao: string, meta: string, fonte: string}
     */
    public function orcar(int $businessId, string $plano, int $meses): array
    {
        $rotulo = collect($this->precos->planos())->firstWhere('plano', $plano)['rotulo'] ?? null;
        if ($rotulo === null) {
            throw ValidationException::withMessages(['plano' => 'Escolha um dos planos da tabela.']);
        }
        if (! in_array($meses, self::MESES, true)) {
            throw ValidationException::withMessages(['meses' => 'Escolha a duração: 6, 12, 18, 24 ou 36 meses.']);
        }
        $ativos = $this->associadosAtivos($businessId);
        $mensal = $this->precos->mensal($plano, $ativos);
        if ($mensal === null) {
            throw ValidationException::withMessages(['plano' => 'Com este número de associados o plano é sob consulta. Fale com a VivaFibro.']);
        }

        return [
            'plano' => $plano, 'rotulo' => (string) $rotulo, 'ativos' => $ativos, 'meses' => $meses,
            'mensal' => $mensal, 'total' => round($mensal * $meses, 2),
            'descricao' => self::PREFIXO." — plano VivaFibro {$rotulo}, {$meses} meses",
            'meta' => "Cadastro, ficha única e área no celular para os associados ({$ativos} ativos hoje); laudo e direitos acompanhados; prestação de contas com os números do sistema.",
            'fonte' => $this->precos->fonte(),
        ];
    }

    public function incluir(Projeto $p, string $plano, int $meses, Authenticatable $user): PlanoItem
    {
        $orcado = $this->orcar((int) $p->business_id, $plano, $meses);

        return DB::transaction(function () use ($p, $orcado) {
            Projeto::query()->whereKey($p->id)->lockForUpdate()->first();
            if ($this->rubricaAtual($p) !== null) {
                throw ValidationException::withMessages(['plano' => 'O projeto já tem a rubrica de tecnologia. Tire a atual do plano de trabalho para orçar outra.']);
            }
            $numero = (int) PlanoItem::query()->where('business_id', $p->business_id)->where('projeto_id', (int) $p->id)->max('numero') + 1;

            return PlanoItem::query()->create([
                'business_id' => (int) $p->business_id, 'projeto_id' => (int) $p->id, 'numero' => $numero,
                'descricao' => $orcado['descricao'], 'meta' => $orcado['meta'], 'valor_previsto' => $orcado['total'],
                'origem' => self::ORIGEM, 'rubrica_plano' => $orcado['plano'], 'rubrica_meses' => $orcado['meses'],
            ]);
        });
    }

    public function rubricaAtual(Projeto $p): ?PlanoItem
    {
        return PlanoItem::query()->where('business_id', $p->business_id)->where('projeto_id', $p->id)
            ->whereNull('removido_em')->where('origem', self::ORIGEM)->first();
    }

    /**
     * O que a proposta imprime: o valor recalculado agora pela tabela aprovada (plano e meses
     * gravados na rubrica), nunca o `valor_previsto` do item. `divergente` quando o item gravado não
     * bate com o recalculado (associados mudaram ou o valor foi mexido fora do orçamento).
     *
     * @return array{item: PlanoItem, orcado: array{plano: string, rotulo: string, ativos: int, meses: int, mensal: float, total: float, descricao: string, meta: string, fonte: string}, total: float, gravado: float, divergente: bool}
     */
    public function dadosDaProposta(Projeto $p): array
    {
        $item = $this->rubricaAtual($p);
        if ($item === null || $item->rubrica_plano === null || $item->rubrica_meses === null) {
            throw ValidationException::withMessages(['plano' => 'Inclua a rubrica de tecnologia antes de gerar a proposta.']);
        }
        $orcado = $this->orcar((int) $p->business_id, (string) $item->rubrica_plano, (int) $item->rubrica_meses);
        $gravado = round((float) $item->valor_previsto, 2);

        return ['item' => $item, 'orcado' => $orcado, 'total' => $orcado['total'], 'gravado' => $gravado,
            'divergente' => abs($gravado - (float) $orcado['total']) >= 0.01];
    }

    /** Proposta em PDF da rubrica que está no plano de trabalho. */
    public function proposta(Projeto $p): Response
    {
        $dados = $this->dadosDaProposta($p);
        $item = $dados['item'];
        $e = static fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $dinheiro = static fn (float $v) => 'R$&nbsp;'.number_format($v, 2, ',', '.');
        $total = $dados['total'];
        $aviso = $dados['divergente']
            ? '<p class="mut">O plano de trabalho registra '.$dinheiro($dados['gravado']).' para este item; esta proposta usa o valor recalculado hoje pela tabela aprovada. Atualize a rubrica no plano de trabalho.</p>'
            : '';
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11pt;color:#1f1d1a}'
            .'h1{font-size:16pt;margin:0 0 4pt}h2{font-size:12pt;margin:14pt 0 4pt}.mut{color:#6b665e}table{width:100%;border-collapse:collapse}'
            .'td,th{border-bottom:1px solid #ddd;padding:5pt;text-align:left}.n{text-align:right}</style></head><body>'
            .'<h1>Proposta — rubrica de tecnologia</h1><p class="mut">'.$e($p->titulo).' · '.$e($p->proponente_nome).'</p>'
            .'<h2>O que é</h2><p>'.$e($item->descricao).'.</p><p>'.$e($item->meta).'</p>'
            .'<h2>Valor</h2><table><tr><th>Item do plano de trabalho</th><th class="n">Valor previsto</th></tr>'
            .'<tr><td>'.$item->numero.'. '.$e($item->descricao).'</td><td class="n">'.$dinheiro($total).'</td></tr></table>'
            .'<p class="mut">'.$e($this->precos->fonte()).' O valor não foi digitado: sai da tabela aprovada e do número de associados ativos hoje ('.$dados['orcado']['ativos'].'), recalculado ao gerar esta proposta.</p>'
            .$aviso
            .'<p class="mut">Gerado em '.now()->format('d/m/Y').'.</p></body></html>';

        return new Response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="proposta-tecnologia-projeto-'.$p->id.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
