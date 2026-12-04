<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Aposentadoria;
use Modules\Associacoes\Entities\Associada;
use Modules\Direitos\Services\SimuladorLc142;
use Modules\Juridico\Services\Cnis\LeitorCnis;
use Modules\Juridico\Services\SimulacaoDoCaso;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * "Minha aposentadoria" do associado (US-ASSOC-038 · ADR 0486 D3). Conta SÓ TEMPO, pela LC 142, sobre o
 * extrato do CNIS que o próprio associado envia. As regras são dos donos: o {@see LeitorCnis} lê o extrato e o
 * {@see SimulacaoDoCaso} faz a conta do {@see SimuladorLc142}; aqui só se guarda o que o associado mandou e se
 * monta o que a tela mostra.
 *
 *  - Guarda os vínculos lidos, nunca o PDF.
 *  - O resultado é ESTIMATIVA: o grau e as datas são da avaliação do INSS.
 *  - Só o associado vê (área com link + PIN). A associação não lê esta conta.
 */
class MinhaAposentadoria
{
    /** Tamanho máximo do PDF do extrato, em KB. */
    public const MAX_KB = 5120;

    public function __construct(
        private readonly LeitorCnis $leitor,
        private readonly SimulacaoDoCaso $simulacao,
    ) {}

    /**
     * O que a tela recebe: o extrato (resumo), os dados que o associado informou e a conta, quando dá.
     *
     * @return array{
     *   extrato: array{lido_em: string|null, vinculos: int, pendencias: int, nao_lidas: int}|null,
     *   dados: array{sexo: string|null, nascimento: string|null, deficiencia_desde: string|null},
     *   falta: list<string>,
     *   conta: array<string, mixed>|null
     * }
     */
    public function estado(Associada $associada, ?CarbonImmutable $hoje = null): array
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $linha = $this->linha($associada);

        $extrato = null;
        if ($linha !== null && is_array($linha->vinculos) && $linha->vinculos !== []) {
            $resumo = (array) ($linha->resumo ?? []);
            $extrato = [
                'lido_em' => $linha->extrato_lido_em?->toDateString(),
                'vinculos' => (int) ($resumo['vinculos'] ?? 0),
                'pendencias' => (int) ($resumo['pendencias'] ?? 0),
                'nao_lidas' => (int) ($resumo['nao_lidas'] ?? 0),
            ];
        }
        $dados = [
            'sexo' => $linha?->sexo,
            'nascimento' => $linha?->nascimento?->toDateString(),
            'deficiencia_desde' => $linha?->deficiencia_desde?->toDateString(),
        ];

        $falta = [];
        if ($extrato === null) {
            $falta[] = 'extrato';
        }
        foreach (['sexo', 'nascimento', 'deficiencia_desde'] as $campo) {
            if ($dados[$campo] === null) {
                $falta[] = $campo;
            }
        }

        $conta = null;
        if ($falta === [] && $linha !== null) {
            $conta = $this->conta($linha, $hoje);
        }

        return ['extrato' => $extrato, 'dados' => $dados, 'falta' => $falta, 'conta' => $conta];
    }

    /**
     * Lê o PDF do extrato do CNIS e guarda só os vínculos. O PDF não fica.
     *
     * @throws InvalidArgumentException quando o PDF não abre ou não é o extrato do CNIS
     */
    public function lerExtrato(Associada $associada, string $caminhoPdf, ?CarbonImmutable $hoje = null): Aposentadoria
    {
        try {
            $texto = (new Parser())->parseFile($caminhoPdf)->getText();
        } catch (Throwable) {
            throw new InvalidArgumentException('Não consegui abrir este PDF. Baixe de novo o extrato no Meu INSS e envie.');
        }

        try {
            $lido = $this->leitor->ler($texto, $hoje);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Este PDF não parece o extrato do CNIS. No Meu INSS, baixe o "Extrato de contribuição (CNIS)".');
        }
        if ($lido['vinculos'] === []) {
            throw new InvalidArgumentException('Não consegui ler os vínculos deste extrato. Peça ajuda ao advogado da associação.');
        }

        $linha = $this->linhaOuNova($associada);
        $linha->fill([
            'vinculos' => $lido['vinculos'],
            'resumo' => $lido['resumo'] + ['nao_lidas' => count($lido['nao_lidas'])],
            'extrato_lido_em' => now(),
        ])->save();

        return $linha;
    }

    /**
     * Sexo, nascimento e desde quando tem a deficiência (mês e ano bastam: o dia vira 1º).
     *
     * @param  array{sexo?: string|null, nascimento?: string|null, deficiencia_desde?: string|null}  $dados
     */
    public function salvarDados(Associada $associada, array $dados, ?CarbonImmutable $hoje = null): Aposentadoria
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $linha = $this->linhaOuNova($associada);

        if (array_key_exists('sexo', $dados) && $dados['sexo'] !== null) {
            $sexo = strtoupper(trim((string) $dados['sexo']));
            if (! in_array($sexo, ['F', 'M'], true)) {
                throw new InvalidArgumentException('Escolha mulher ou homem.');
            }
            $linha->sexo = $sexo;
        }
        if (array_key_exists('nascimento', $dados) && $dados['nascimento'] !== null) {
            $nasc = CarbonImmutable::parse((string) $dados['nascimento'])->startOfDay();
            if ($nasc->greaterThan($hoje) || $nasc->lessThan($hoje->subYears(120))) {
                throw new InvalidArgumentException('Confira a data de nascimento.');
            }
            $linha->nascimento = Carbon::instance($nasc);
        }
        if (array_key_exists('deficiencia_desde', $dados) && $dados['deficiencia_desde'] !== null) {
            $desde = CarbonImmutable::parse((string) $dados['deficiencia_desde'])->startOfMonth();
            if ($desde->greaterThan($hoje)) {
                throw new InvalidArgumentException('A data da deficiência não pode ser no futuro.');
            }
            if ($linha->nascimento !== null && $desde->lessThan(CarbonImmutable::parse($linha->nascimento)->startOfMonth())) {
                throw new InvalidArgumentException('A data da deficiência não pode ser antes do nascimento.');
            }
            $linha->deficiencia_desde = Carbon::instance($desde);
        }
        $linha->save();

        return $linha;
    }

    /** Apaga tudo o que o associado mandou para esta conta. */
    public function apagar(Associada $associada): int
    {
        return Aposentadoria::withoutGlobalScopes() // SUPERADMIN: área pública; business e associado vêm do token.
            ->where('business_id', (int) $associada->business_id)
            ->where('associada_id', (int) $associada->id)
            ->delete();
    }

    /** @return array<string, mixed> */
    private function conta(Aposentadoria $linha, CarbonImmutable $hoje): array
    {
        $sexo = (string) $linha->sexo;
        $idade = $linha->nascimento !== null ? (int) CarbonImmutable::parse($linha->nascimento)->diffInYears($hoje) : null;
        $r = $this->simulacao->simularDesde(
            (array) $linha->vinculos,
            $linha->deficiencia_desde?->toDateString(),
            $sexo,
            $idade,
            $hoje->toDateString(),
        );

        $diasCom = (int) $r['dias_com_deficiencia'];
        $diasSem = (int) $r['dias_sem_deficiencia'];
        $graus = array_map(static fn (array $g) => [
            'grau' => $g['grau'],
            'requisito_anos' => intdiv((int) $g['requisito_meses'], 12),
            'requisito_meses' => (int) $g['requisito_meses'],
            'apurado_meses' => min((int) $g['apurado_meses'], (int) $g['requisito_meses']),
            'falta_meses' => (int) $g['falta_meses'],
            'atingido' => (bool) $g['atingido'],
        ], $r['graus']);

        $i = $r['idade'];

        return [
            'total_meses' => intdiv($diasCom + $diasSem, 30),
            'com_deficiencia_meses' => intdiv($diasCom, 30),
            'sem_deficiencia_meses' => intdiv($diasSem, 30),
            'graus' => $graus,
            'idade' => [
                'idade_minima' => (int) $i['idade_minima'],
                'requisito_meses' => (int) $i['requisito_meses'],
                'apurado_meses' => min((int) $i['meses_com_deficiencia'], (int) $i['requisito_meses']),
                'falta_meses' => (int) $i['falta_meses'],
                'falta_anos_idade' => $i['falta_anos_idade'],
                'atingido' => $i['atingido'],
            ],
            'versao' => $r['versao'],
        ];
    }

    private function linha(Associada $associada): ?Aposentadoria
    {
        return Aposentadoria::withoutGlobalScopes() // SUPERADMIN: área pública; business e associado vêm do token.
            ->where('business_id', (int) $associada->business_id)
            ->where('associada_id', (int) $associada->id)
            ->first();
    }

    private function linhaOuNova(Associada $associada): Aposentadoria
    {
        return $this->linha($associada) ?? new Aposentadoria([
            'business_id' => (int) $associada->business_id,
            'associada_id' => (int) $associada->id,
        ]);
    }
}
