<?php

namespace Modules\Ponto\Services;

use App\Util\OtelHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Support\Privacy\PiiRedactor;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Importacao;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Entities\Rep;

/**
 * Parser de arquivos AFD nos DOIS leiautes que chegam ao Ponto, detectados pelo
 * FORMATO de cada registro (não por flag do usuário):
 *
 *   - Portaria MTE 1510/2009 (legado — ADR 0413 W7 mantém a importação):
 *     tipo 3 = NSR(9) + tipo + data DDMMAAAA(8) + hora HHMM(4) + PIS(12) — 34 posições.
 *     Colaborador resolvido por PIS.
 *   - Portaria MTP 671/2021 (leiaute "004", gov.br "Leiaute do Arquivo Fonte de Dados"):
 *     tipo 3 (REP-C/REP-A) = NSR + tipo + DH "AAAA-MM-ddThh:mm:00ZZZZZ"(24) + CPF(12) + CRC-16 — 50;
 *     tipo 7 (REP-P) = mesmas posições de DH/CPF + DH gravação + coletor + on/off + SHA-256 — 137;
 *     tipo 1 = 302 posições (nº fabricação/INPI em 190-206); trailer = "999999999" + contadores
 *     com o tipo "9" na posição 64; última linha = assinatura digital. Colaborador por CPF.
 *     A hora gravada é a de parede do DH (o fuso ZZZZZ é descartado), como no 1510.
 *
 * Layout posicional ISO-8859-1, um registro por linha; primeiros 9 chars = NSR,
 * char 10 = tipo (exceto o trailer 671). CRC-16 e hash SHA-256 NÃO são validados aqui.
 * Nunca UPDATE/DELETE em ponto_marcacoes: só insere via MarcacaoService (append-only).
 */
class AfdParserService
{
    /** @var array */
    private $parsers = [
        '1' => 'parseHeader',
        '2' => 'parseEmpresa',
        '3' => 'parseMarcacao',
        '4' => 'parseAjuste',
        '5' => 'parseEmpregado',
        '6' => 'parseEvento',
        '7' => 'parseRetificacaoAnterior',
        '8' => 'parseRetificacaoPosterior',
        '9' => 'parseTrailer',
    ];

    /**
     * Rep corrente (determinado pelo header — tipo 1).
     * @var Rep|null
     */
    private $repAtual = null;

    /** @var array Contadores por tipo de registro */
    private $contadores = [];

    /** @var string|null Hash do último tipo 7 (671) lido — base do encadeamento SHA-256. */
    private $hashAnterior7 = null;

    /** @var array<int, int>|null Contadores declarados no trailer (tipo => qtd); null = sem trailer. */
    private $trailerDeclarado = null;

    /** @var bool O arquivo trouxe cabeçalho (tipo 1)? Sem ele é exportação parcial, sem trailer. */
    private $temCabecalho = false;

    /** @var array<int,string> Tipos 4/5/6 lidos, já descritos sem PII (ajuste, cadastro, evento). */
    private $registrosRep = [];

    /** @var MarcacaoService */
    protected $marcacoes;

    public function __construct(MarcacaoService $marcacoes)
    {
        $this->marcacoes = $marcacoes;
    }

    public function processar(Importacao $importacao)
    {
        // D9.a Wave 16 OTel — processamento AFD/AFDT (Portaria 671/2021 Anexo I).
        // Hot-path: pode demorar minutos pra arquivos grandes. NÃO inclui caminho
        // do arquivo no span (pode conter dados sensíveis); só importacao_id+hash.
        return OtelHelper::span('ponto.afd.processar', [
            'module'         => 'Ponto',
            'business_id'    => (int) $importacao->business_id,
            'importacao_id'  => (int) $importacao->id,
            'tipo'           => $importacao->tipo,
            'hash_arquivo'   => substr((string) $importacao->hash_arquivo, 0, 16),
            'tamanho_bytes'  => (int) $importacao->tamanho_bytes,
        ], function () use ($importacao) {
            return $this->processarInterno($importacao);
        });
    }

    /**
     * @internal Corpo real de processar() — separado para wrap OTel D9.a Wave 16.
     */
    private function processarInterno(Importacao $importacao)
    {
        $importacao->update([
            'estado'      => Importacao::ESTADO_PROCESSANDO,
            'iniciado_em' => now(),
        ]);

        $caminho = $importacao->caminhoAbsoluto(); // disco privado (lote 0.5)
        $handle = @fopen($caminho, 'r');
        if (!$handle) {
            $importacao->update([
                'estado'       => Importacao::ESTADO_FALHOU,
                'log'          => 'Não foi possível abrir o arquivo: ' . $caminho,
                'concluido_em' => now(),
            ]);
            return;
        }

        $total = 0;
        $sucesso = 0;
        $erros = 0;
        $pisNaoCadastrados = []; // PIS => quantidade (para diagnóstico agregado)
        $erroAmostras = [];
        $avisos = []; // integridade (CRC-16 / hash): registra, NÃO rejeita — decisão [W] 2026-09-28
        $encoding = config('pontowr2.afd.encoding', 'ISO-8859-1');

        $this->repAtual = null;
        $this->contadores = [];
        $this->hashAnterior7 = null;
        $this->trailerDeclarado = null;
        $this->temCabecalho = false;
        $this->registrosRep = [];

        try {
            while (($linha = fgets($handle)) !== false) {
                $total++;
                $bruto = rtrim($linha, "\r\n"); // bytes originais (ISO-8859-1): base do CRC-16
                $linha = mb_convert_encoding($bruto, 'UTF-8', $encoding);
                if (strlen($linha) < 10 || strpos($linha, 'ASSINATURA_DIGITAL_EM_ARQUIVO_P7S') === 0) {
                    continue; // linha vazia/curta ou assinatura digital do REP-A/REP-P (671)
                }

                $tipoRegistro = $this->ehTrailer($linha) ? '9' : substr($linha, 9, 1);
                $parser = isset($this->parsers[$tipoRegistro]) ? $this->parsers[$tipoRegistro] : null;
                if (!$parser) {
                    $erros++;
                    continue;
                }

                $this->contadores[$tipoRegistro] = isset($this->contadores[$tipoRegistro])
                    ? $this->contadores[$tipoRegistro] + 1
                    : 1;

                $aviso = $this->avisoIntegridade($linha, $bruto, $tipoRegistro);
                if ($aviso !== null) {
                    $avisos[] = $aviso;
                }

                // Se é uma marcação (tipo 3/7/8) e ainda não temos REP (arquivo sem header tipo 1),
                // gera REP de fallback vinculado ao arquivo. Isso permite processar AFDs "parciais"
                // que alguns equipamentos exportam contendo apenas marcações.
                if (in_array($tipoRegistro, ['3', '7', '8'], true) && $this->repAtual === null) {
                    $this->repAtual = $this->repFallback($importacao);
                }

                try {
                    $this->$parser($linha, $importacao);
                    $sucesso++;
                } catch (CpfNaoCadastradoException $e) {
                    $erros++;
                    $cpf = 'CPF ' . $e->getCpfMascarado();
                    $pisNaoCadastrados[$cpf] = ($pisNaoCadastrados[$cpf] ?? 0) + 1;
                } catch (PisNaoCadastradoException $e) {
                    $erros++;
                    $pis = 'PIS ' . $e->getPisMascarado();
                    $pisNaoCadastrados[$pis] = ($pisNaoCadastrados[$pis] ?? 0) + 1;
                } catch (\Throwable $e) {
                    $erros++;
                    if (count($erroAmostras) < 20) {
                        // Wave 11 D7.a — exception message pode conter PIS (parseMarcacao
                        // lança "PIS inválido (NSR ...)" com valor cru). LGPD Art. 7º:
                        // amostras de erro vão pra storage + UI admin → PII deve ir mascarada.
                        $msg = app(PiiRedactor::class)->redact($e->getMessage());

                        $erroAmostras[] = [
                            'linha' => $total,
                            'nsr'   => (int) substr($linha, 0, 9),
                            'tipo'  => $tipoRegistro,
                            'erro'  => $msg,
                        ];
                    }
                }

                if ($total % 100 === 0) {
                    $importacao->update([
                        'linhas_total'       => $total,
                        'linhas_processadas' => $total,
                        'linhas_sucesso'     => $sucesso,
                        'linhas_erro'        => $erros,
                    ]);
                }
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            // Garante update final de estado mesmo em caso de exception inesperada.
            $estadoFinal = $erros > 0
                ? Importacao::ESTADO_CONCLUIDA_COM_ERROS
                : Importacao::ESTADO_CONCLUIDA;

            // Se houve PIS não cadastrados, consolida no log + prepend nas amostras.
            $log = null;
            if (!empty($pisNaoCadastrados)) {
                $linhas = [];
                arsort($pisNaoCadastrados);
                $linhas[] = 'PIS/CPF não cadastrados como Colaborador ('
                    . count($pisNaoCadastrados) . ' distintos, ' . array_sum($pisNaoCadastrados) . ' marcações):';
                foreach ($pisNaoCadastrados as $pis => $qtd) {
                    $linhas[] = "  - {$pis}: {$qtd} marcação(ões)";
                }
                $linhas[] = '';
                $linhas[] = 'Cadastre esses PIS/CPF em /ponto/colaboradores e re-importe o arquivo.';
                $log = implode("\n", $linhas);

                // Também adiciona no topo das amostras de erro (se sobrar espaço).
                foreach ($pisNaoCadastrados as $pis => $qtd) {
                    if (count($erroAmostras) >= 20) break;
                    array_unshift($erroAmostras, [
                        'linha' => null,
                        'nsr'   => null,
                        'tipo'  => '3',
                        'erro'  => "{$pis} não cadastrado como Colaborador ({$qtd} marcações ignoradas).",
                    ]);
                }
            }

            // Trailer e tipos 4/5/6 (Portaria 671/2021): ficam no log, que vai à tela da importação.
            $conferencia = $this->conferenciaDoTrailer();
            if ($conferencia !== null) {
                $log = ($log !== null ? $log . "\n\n" : '') . $conferencia;
            }
            $resumoRep = $this->resumoRegistrosRep();
            if ($resumoRep !== null) {
                $log = ($log !== null ? $log . "\n\n" : '') . $resumoRep;
            }

            if (!empty($avisos)) {
                $linhas = ['Avisos de integridade (' . count($avisos)
                    . ' registro(s) — importados assim mesmo, o arquivo NÃO foi rejeitado):'];
                foreach (array_slice($avisos, 0, 20) as $aviso) {
                    $linhas[] = '  - ' . $aviso;
                }
                if (count($avisos) > 20) {
                    $linhas[] = '  … e mais ' . (count($avisos) - 20) . '.';
                }
                $log = ($log !== null ? $log . "\n\n" : '') . implode("\n", $linhas);
            }

            $importacao->update([
                'estado'             => $estadoFinal,
                'linhas_total'       => $total,
                'linhas_processadas' => $total,
                'linhas_sucesso'     => $sucesso,
                'linhas_erro'        => $erros,
                'erros_amostra'      => $erroAmostras,
                'log'                => $log,
                'concluido_em'       => now(),
            ]);

            // D9.b Wave 16 — log estruturado conclusão AFD (cron/queue worker).
            // Tier 0 multi-tenant: business_id sempre presente. PII: zero — só
            // ids numéricos + contadores agregados (pis_nao_cadastrados é COUNT,
            // não lista valores). Útil pra alertas: linhas_erro > 0 em prod.
            Log::info('ponto.afd.processar.concluido', [
                'business_id'                  => $importacao->business_id,
                'importacao_id'                => $importacao->id,
                'tipo'                         => $importacao->tipo,
                'estado_final'                 => $estadoFinal,
                'linhas_total'                 => $total,
                'linhas_sucesso'               => $sucesso,
                'linhas_erro'                  => $erros,
                'pis_nao_cadastrados_distintos' => count($pisNaoCadastrados),
                'avisos_integridade'           => count($avisos),
                'trailer_confere'              => $conferencia === null,
                'registros_rep_sem_marcacao'   => count($this->registrosRep),
            ]);
        }
    }

    /**
     * Cria (ou recupera) um REP fallback quando o AFD não traz cabeçalho (tipo 1).
     * Identificador usa o hash do arquivo para ser estável entre re-importações.
     */
    protected function repFallback(Importacao $importacao)
    {
        $identificador = 'AFD-' . substr($importacao->hash_arquivo ?: md5((string) $importacao->id), 0, 13);

        $rep = Rep::where('business_id', $importacao->business_id)
            ->where('identificador', $identificador)
            ->first();

        if (!$rep) {
            $rep = Rep::create([
                'business_id'   => $importacao->business_id,
                'tipo'          => Rep::TIPO_REP_C,
                'identificador' => $identificador,
                'descricao'     => 'REP inferido — AFD sem cabeçalho (importação #' . $importacao->id . ')',
                'cnpj'          => null,
                'ultimo_nsr'    => 0,
                'ativo'         => true,
            ]);
        }

        return $rep;
    }

    /**
     * Tipo 1 — Cabeçalho. Identifica REP e cria se não existir.
     *
     * Leiaute 1510/2009 (Anexo I, com a Portaria 2233/2009), 232 posições:
     *   NSR 001-009 · tipo 010 · tipo ident empregador 011 · CNPJ/CPF 012-025 · CEI 026-037
     *   · razão social 038-187 · nº fabricação do REP 188-204 · data inicial 205-212
     *   · data final 213-220 · data geração 221-228 · hora geração 229-232.
     * O 1510 só conhece o REP convencional, daí REP_C. O leiaute 671 (302 posições) é
     * detectado antes, pelo campo de data e hora de geração.
     */
    protected function parseHeader($linha, Importacao $importacao)
    {
        $this->temCabecalho = true;

        if (strlen($linha) >= 302 && $this->ehDataHora671(substr($linha, 226, 24))) {
            // Leiaute 671: CNPJ/CPF 012-025, nº fabricação (REP-C) / processo (REP-A) / INPI (REP-P) 190-206.
            $this->repAtual = $this->repDoCabecalho(
                $importacao,
                trim(substr($linha, 189, 17)),
                trim(substr($linha, 11, 14)),
                Rep::TIPO_REP_C
            );
            return;
        }

        if (strlen($linha) < 204) {
            throw new \RuntimeException('Cabeçalho AFD muito curto (esperado 232 posições no leiaute 1510).');
        }

        $this->repAtual = $this->repDoCabecalho(
            $importacao,
            trim(substr($linha, 187, 17)),
            trim(substr($linha, 11, 14)),
            Rep::TIPO_REP_C
        );
    }

    /** Recupera (ou cria) o REP identificado no cabeçalho, no business da importação. */
    protected function repDoCabecalho(Importacao $importacao, $identificador, $cnpj, $tipoRep)
    {
        if ($identificador === '') {
            throw new \RuntimeException('Identificador de REP ausente no cabeçalho.');
        }

        $rep = Rep::where('business_id', $importacao->business_id)
            ->where('identificador', $identificador)
            ->first();

        return $rep ?: Rep::create([
            'business_id'   => $importacao->business_id,
            'tipo'          => $tipoRep,
            'identificador' => $identificador,
            'descricao'     => 'REP importado via AFD ' . $importacao->id,
            'cnpj'          => $cnpj !== '' ? $cnpj : null,
            'ultimo_nsr'    => 0,
            'ativo'         => true,
        ]);
    }

    /** "AAAA-MM-ddThh:mm:00ZZZZZ" — formato DH da Portaria 671/2021 (24 posições). */
    protected function ehDataHora671($valor)
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{4}$/', (string) $valor);
    }

    /**
     * Trailer: NSR "999999999" e o tipo "9" na ÚLTIMA posição, não na 010 —
     * 1510 = 46 posições (contadores dos tipos 2..5), 671 = 64 (tipos 2..7).
     */
    protected function ehTrailer($linha)
    {
        $n = strlen($linha);

        return ($n === 46 || $n === 64) && strpos($linha, '999999999') === 0 && $linha[$n - 1] === '9';
    }

    /**
     * Confere CRC-16 (671, tipos 1-5) e o encadeamento SHA-256 (671, tipo 7). Devolve o texto
     * do aviso ou null. NUNCA lança: integridade divergente é aviso, não rejeição ([W] 2026-09-28).
     * O 1510 não tem CRC nem hash. O 1º tipo 7 do arquivo não é conferido — o registro anterior
     * pode estar fora do arquivo. ⚠️ Premissa: o hash é SHA-256 da concatenação crua das
     * posições 001-073 + o hash anterior (a norma lista os campos, não o separador).
     */
    protected function avisoIntegridade($linha, $bruto, $tipo)
    {
        $eh671 = $tipo === '1'
            ? strlen($linha) >= 302 && $this->ehDataHora671(substr($linha, 226, 24))
            : strlen($linha) >= 34 && $this->ehDataHora671(substr($linha, 10, 24));
        if (!$eh671) {
            return null;
        }

        $nsr = (int) substr($linha, 0, 9);

        if (in_array($tipo, ['1', '2', '3', '4', '5'], true)) {
            $informado = strtoupper(substr($bruto, -4));
            $calculado = self::crc16Kermit(substr($bruto, 0, -4));

            return $informado === $calculado
                ? null
                : "NSR {$nsr} (tipo {$tipo}): CRC-16 do arquivo {$informado} ≠ calculado {$calculado}";
        }

        if ($tipo === '7' && strlen($linha) >= 137) {
            $informado = strtolower(substr($linha, 73, 64));
            $anterior = $this->hashAnterior7;
            $this->hashAnterior7 = $informado;

            if ($anterior === null || hash_equals(hash('sha256', substr($linha, 0, 73) . $anterior), $informado)) {
                return null;
            }

            return "NSR {$nsr} (tipo 7): hash SHA-256 não encadeia com o registro anterior";
        }

        return null;
    }

    /** CRC-16/KERMIT (CCITT-TRUE), exigido pelo leiaute 671 — "123456789" = 2189. */
    public static function crc16Kermit($dados)
    {
        $crc = 0;
        for ($i = 0, $n = strlen($dados); $i < $n; $i++) {
            $crc ^= ord($dados[$i]);
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 1) ? (($crc >> 1) ^ 0x8408) : ($crc >> 1);
            }
        }

        return sprintf('%04X', $crc);
    }

    protected function parseEmpresa($linha, Importacao $importacao)
    {
        // Tipo 2: log informativo — não persistimos alteração de empresa.
    }

    /**
     * Marcação de ponto — tipo 3 (1510 e 671) e tipo 7 (REP-P no 671).
     * O leiaute é detectado pelo formato do campo de data/hora (ver docblock da classe).
     */
    protected function parseMarcacao($linha, Importacao $importacao)
    {
        $nsrArquivo = (int) substr($linha, 0, 9);

        if (strlen($linha) >= 46 && $this->ehDataHora671(substr($linha, 10, 24))) {
            // Leiaute 671 (tipo 3 REP-C/REP-A e tipo 7 REP-P): DH 011-034 + CPF 035-046.
            $momento = Carbon::createFromFormat('Y-m-d H:i', str_replace('T', ' ', substr($linha, 10, 16)));
            $cpf = substr(trim(substr($linha, 34, 12)), -11);
            if (!preg_match('/^\d{11}$/', $cpf)) {
                throw new \RuntimeException("CPF inválido (NSR {$nsrArquivo}).");
            }

            // Cadastro pode guardar o CPF com máscara — compara só os dígitos.
            $colaborador = Colaborador::where('business_id', $importacao->business_id)
                ->whereRaw("REPLACE(REPLACE(cpf, '.', ''), '-', '') = ?", [$cpf])
                ->first();

            if (!$colaborador) {
                throw new CpfNaoCadastradoException($cpf);
            }
        } else {
            // Leiaute 1510/2009 (legado): data DDMMAAAA + hora HHMM + PIS.
            if (strlen($linha) < 34) {
                throw new \RuntimeException('Registro tipo 3 curto demais.');
            }

            $pis = trim(substr($linha, 22, 12));
            if ($pis === '' || !preg_match('/^\d+$/', $pis) || ltrim($pis, '0') === '') {
                throw new \RuntimeException("PIS inválido (NSR {$nsrArquivo}).");
            }

            $momento = Carbon::createFromFormat('dmYHi', substr($linha, 10, 8) . substr($linha, 18, 4));

            // O AFD grava o PIS em 12 posições com zero à esquerda; o cadastro guarda 11 dígitos,
            // com ou sem máscara. Compara só os dígitos, sem zeros à esquerda (como o CPF do 671).
            $colaborador = Colaborador::where('business_id', $importacao->business_id)
                ->whereRaw(
                    "TRIM(LEADING '0' FROM REPLACE(REPLACE(REPLACE(pis, '.', ''), '-', ''), ' ', '')) = ?",
                    [ltrim($pis, '0')]
                )
                ->first();

            if (!$colaborador) {
                throw new PisNaoCadastradoException($pis);
            }
        }

        if (!$momento) {
            throw new \RuntimeException("Momento inválido (NSR {$nsrArquivo}).");
        }
        $momento->second(0);

        // Dedup: mesma marcação (REP, NSR arquivo) já importada?
        if ($this->repAtual) {
            $jaExiste = Marcacao::where('rep_id', $this->repAtual->id)
                ->where('business_id', $importacao->business_id)
                ->where('colaborador_config_id', $colaborador->id)
                ->whereDate('momento', $momento->toDateString())
                ->whereTime('momento', $momento->format('H:i:s'))
                ->where('origem', Marcacao::ORIGEM_AFD)
                ->exists();

            if ($jaExiste) {
                return; // idempotência de reimport
            }
        }

        $tipo = $this->inferirTipoMarcacao((int) $importacao->business_id, $colaborador->id, $momento);

        $this->marcacoes->registrar([
            'business_id'           => $importacao->business_id,
            'colaborador_config_id' => $colaborador->id,
            'rep_id'                => $this->repAtual ? $this->repAtual->id : null,
            'momento'               => $momento,
            'origem'                => Marcacao::ORIGEM_AFD,
            'tipo'                  => $tipo,
            'usuario_criador_id'    => $importacao->usuario_id,
            'dispositivo_id'        => 'afd:' . $importacao->id,
            // O `nsr` acima é o contador interno; este é o que o relógio gravou (o AEJ cita este).
            'nsr_origem'            => $nsrArquivo > 0 ? $nsrArquivo : null,
        ]);
    }

    /**
     * Tipos 4, 5 e 6 não viram marcação, mas são trilha do REP (Portaria 671/2021, Anexo I):
     * antes eram descartados em silêncio. Agora cada um vira uma linha descritiva no log da
     * importação — só NSR, data/hora e código; CPF/PIS e nome NUNCA (LGPD Art. 6º III).
     * O arquivo original continua guardado, com o registro inteiro.
     *
     * Posições lidas (as que o leiaute fixa logo depois do tipo; o resto não é lido):
     *   671  — DH 011-034 (24, "AAAA-MM-ddThh:mm:00ZZZZZ"); tipo 4: DH ajustada 035-058;
     *          tipo 5: operação 035 (I/A/E); tipo 6: código do evento 035-036.
     *   1510 — data 011-018 (DDMMAAAA) + hora 019-022; tipo 4: data/hora ajustada 023-034;
     *          tipo 5: operação 023 (I/A/E).
     * Campo que não bate com o formato esperado é omitido, nunca inventado.
     */
    protected function parseAjuste($linha, Importacao $importacao)
    {
        // Tipo 4 — ajuste do relógio do REP.
        $de = $this->dataHoraDoRegistro($linha, 10);
        $para = $this->ehDataHora671(substr($linha, 10, 24))
            ? $this->dataHoraDoRegistro($linha, 34)
            : $this->dataHora1510(substr($linha, 22, 12));
        $this->anotarRegistroRep($linha, 'ajuste do relógio'
            . ($de !== null ? " de {$de}" : '')
            . ($para !== null ? " para {$para}" : ''));
    }

    protected function parseEmpregado($linha, Importacao $importacao)
    {
        // Tipo 5 — inclusão/alteração/exclusão de empregado no REP.
        $eh671 = $this->ehDataHora671(substr($linha, 10, 24));
        $op = substr($linha, $eh671 ? 34 : 22, 1);
        $nomes = ['I' => 'inclusão', 'A' => 'alteração', 'E' => 'exclusão'];
        $this->anotarRegistroRep($linha, 'cadastro de empregado'
            . (isset($nomes[$op]) ? " ({$nomes[$op]})" : ''));
    }

    protected function parseEvento($linha, Importacao $importacao)
    {
        // Tipo 6 — evento sensível do REP (abertura, bateria, falha etc.).
        $codigo = substr($linha, 34, 2);
        $this->anotarRegistroRep($linha, 'evento sensível do REP'
            . (ctype_digit($codigo) ? " código {$codigo}" : ''));
    }

    private function anotarRegistroRep($linha, $descricao)
    {
        $dh = $this->dataHoraDoRegistro($linha, 10);
        $this->registrosRep[] = 'NSR ' . (int) substr($linha, 0, 9)
            . ($dh !== null ? " ({$dh})" : '') . ': ' . $descricao;
    }

    /** DH do 671 (24) ou data+hora do 1510 (12) a partir da posição dada; null se não bate. */
    private function dataHoraDoRegistro($linha, $inicio)
    {
        $dh = substr($linha, $inicio, 24);
        if ($this->ehDataHora671($dh)) {
            return substr($dh, 8, 2) . '/' . substr($dh, 5, 2) . '/' . substr($dh, 0, 4) . ' ' . substr($dh, 11, 5);
        }

        return $this->dataHora1510(substr($linha, $inicio, 12));
    }

    private function dataHora1510($v)
    {
        if (!preg_match('/^(\d{2})(\d{2})(\d{4})(\d{2})(\d{2})$/', (string) $v, $m) || !checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return "{$m[1]}/{$m[2]}/{$m[3]} {$m[4]}:{$m[5]}";
    }

    /** @return string|null resumo dos tipos 4/5/6 para o log; null se o arquivo não tem nenhum */
    private function resumoRegistrosRep()
    {
        if ($this->registrosRep === []) {
            return null;
        }
        $linhas = ['Registros do REP sem marcação (' . count($this->registrosRep)
            . ' — ajuste de relógio, cadastro de empregado ou evento sensível):'];
        foreach (array_slice($this->registrosRep, 0, 50) as $r) {
            $linhas[] = '  - ' . $r;
        }
        if (count($this->registrosRep) > 50) {
            $linhas[] = '  … e mais ' . (count($this->registrosRep) - 50) . '.';
        }

        return implode("\n", $linhas);
    }

    protected function parseRetificacaoAnterior($linha, Importacao $importacao)
    {
        // Tipo 7 — no 671 é a marcação do REP-P (mesmas posições de DH/CPF do tipo 3);
        // em arquivos legados era tratado como retificação. Nos dois casos vira Marcacao.
        $this->parseMarcacao($linha, $importacao);
    }

    protected function parseRetificacaoPosterior($linha, Importacao $importacao)
    {
        // Tipo 8 — Retificação por marcação posterior. Mesmo tratamento.
        $this->parseMarcacao($linha, $importacao);
    }

    /**
     * Tipo 9 — Trailer: "999999999" + um contador de 9 dígitos por tipo + "9" no fim.
     * 671 (64 posições) conta os tipos 2..7; 1510 (46) conta os tipos 2..5.
     * Aqui só guardamos o declarado; a conferência contra o lido é no fim do arquivo
     * (`conferenciaDoTrailer`), porque registro depois do trailer também conta.
     */
    protected function parseTrailer($linha, Importacao $importacao)
    {
        $tipos = strlen($linha) === 64 ? ['2', '3', '4', '5', '6', '7'] : ['2', '3', '4', '5'];
        $declarado = [];
        foreach ($tipos as $i => $tipo) {
            $campo = substr($linha, 9 + $i * 9, 9);
            if (!ctype_digit($campo)) {
                throw new \RuntimeException('Trailer com contador não numérico (tipo ' . $tipo . ').');
            }
            $declarado[$tipo] = (int) $campo;
        }
        $this->trailerDeclarado = $declarado;
    }

    /**
     * Confere o trailer contra o que o arquivo trouxe. Arquivo com cabeçalho e SEM trailer,
     * ou com contagem menor que a declarada, é o sinal de arquivo truncado (cópia
     * interrompida, pendrive removido): antes passava sem aviso nenhum.
     * Como os avisos de CRC/hash ([W] 2026-09-28), aqui se REGISTRA, não se rejeita: o que
     * foi lido já foi importado, e o operador decide se pede o arquivo de novo.
     *
     * @return string|null texto para o log; null quando confere (ou arquivo sem cabeçalho,
     *                     que é exportação parcial e não tem trailer por construção)
     */
    private function conferenciaDoTrailer()
    {
        if ($this->trailerDeclarado === null) {
            return $this->temCabecalho
                ? 'Conferência do trailer: o arquivo tem cabeçalho mas termina sem o registro '
                    . 'final (tipo 9). Pode estar TRUNCADO — confira com o arquivo do relógio.'
                : null;
        }

        $divergencias = [];
        foreach ($this->trailerDeclarado as $tipo => $qtd) {
            $lido = isset($this->contadores[$tipo]) ? (int) $this->contadores[$tipo] : 0;
            if ($lido !== $qtd) {
                $divergencias[] = "  - tipo {$tipo}: o trailer declara {$qtd}, o arquivo trouxe {$lido}";
            }
        }
        if ($divergencias === []) {
            return null;
        }

        return implode("\n", array_merge(
            ['Conferência do trailer: as contagens NÃO batem — o arquivo pode estar truncado ou alterado:'],
            $divergencias
        ));
    }

    /**
     * Infere tipo de marcação (ENTRADA/SAIDA/ALMOCO_*) pela sequência já persistida
     * para o colaborador no mesmo dia.
     *
     * Pela posição na jornada (`JornadaDoDia`: o turno da noite é um só, mesmo passando da
     * meia-noite): entrada, saída para o almoço, volta e saída. Do quinto em diante, entrada e
     * saída alternadas. O relógio não diz o tipo; ele grava só a hora.
     */
    protected function inferirTipoMarcacao(int $businessId, $colaboradorId, Carbon $momento)
    {
        if (! app(ParametrosDaEmpresa::class)->contaNova($businessId)) {
            // Como era antes: pela contagem de batidas na data do calendário.
            $qtd = Marcacao::where('business_id', $businessId)->where('colaborador_config_id', $colaboradorId)
                ->whereDate('momento', $momento->toDateString())
                ->whereNotIn('origem', [Marcacao::ORIGEM_ANULACAO])
                ->count();

            return [Marcacao::TIPO_ENTRADA, Marcacao::TIPO_ALMOCO_INICIO, Marcacao::TIPO_ALMOCO_FIM][$qtd] ?? Marcacao::TIPO_SAIDA;
        }

        $posicao = app(JornadaDoDia::class)->posicaoDaProxima($businessId, (int) $colaboradorId, $momento);

        return match (true) {
            $posicao === 1  => Marcacao::TIPO_ALMOCO_INICIO,
            $posicao === 2  => Marcacao::TIPO_ALMOCO_FIM,
            $posicao % 2 === 0 => Marcacao::TIPO_ENTRADA,
            default         => Marcacao::TIPO_SAIDA,
        };
    }
}
