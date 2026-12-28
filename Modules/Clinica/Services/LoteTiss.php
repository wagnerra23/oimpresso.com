<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use DomainException;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\LinhaCuidado\Entities\RegistroConselho;

/**
 * Arquivo do lote de guias de consulta no padrão TISS da ANS (envio de lote, versão 4.03.00, a única aceita a partir
 * de janeiro de 2027). O epílogo
 * leva o MD5 do conteúdo de todos os campos, na ordem do arquivo, como o padrão pede.
 *
 * Antes do primeiro envio real, a clínica confere o arquivo no validador da operadora.
 */
final class LoteTiss
{
    public const VERSAO = '4.03.00';

    private const NS = 'http://www.ans.gov.br/padroes/tiss/schemas';

    /** Conselho profissional na tabela de domínio 26 do TISS. */
    private const CONSELHOS = ['CRM' => '06', 'CRP' => '09', 'CRN' => '07', 'CREFITO' => '05', 'CREF' => '10', 'CRESS' => '01'];

    /** UF na codificação do IBGE (tabela de domínio 59). */
    private const UF = ['RO' => '11', 'AC' => '12', 'AM' => '13', 'RR' => '14', 'PA' => '15', 'AP' => '16', 'TO' => '17', 'MA' => '21', 'PI' => '22', 'CE' => '23', 'RN' => '24', 'PB' => '25', 'PE' => '26',
        'AL' => '27', 'SE' => '28', 'BA' => '29', 'MG' => '31', 'ES' => '32', 'RJ' => '33', 'SP' => '35', 'PR' => '41', 'SC' => '42', 'RS' => '43', 'MS' => '50', 'MT' => '51', 'GO' => '52', 'DF' => '53'];

    /** CBO de cada profissão (CBOS, tabela 24). */
    private const CBO = ['medicina' => '225125', 'psicologia' => '251510', 'nutricao' => '223710', 'servicosocial' => '251605', 'educacaofisica' => '224140', 'terapiaocupacional' => '223905', 'fisio' => '223605'];

    /**
     * @param  list<array<string, mixed>>  $guias
     * @return array{xml: string, hash: string}
     */
    public function montar(object $convenio, int $lote, array $guias, int $businessId): array
    {
        $x = new DOMDocument('1.0', 'ISO-8859-1');
        $raiz = $x->createElementNS(self::NS, 'ans:mensagemTISS');
        $x->appendChild($raiz);
        $agora = Carbon::now();

        $cab = $this->no($raiz, 'cabecalho');
        $id = $this->no($cab, 'identificacaoTransacao');
        $this->no($id, 'tipoTransacao', 'ENVIO_LOTE_GUIAS');
        $this->no($id, 'sequencialTransacao', (string) $lote);
        $this->no($id, 'dataRegistroTransacao', $agora->toDateString());
        $this->no($id, 'horaRegistroTransacao', $agora->format('H:i:s'));
        $this->no($this->no($this->no($cab, 'origem'), 'identificacaoPrestador'), 'codigoPrestadorNaOperadora', (string) $convenio->codigo_prestador);
        $this->no($this->no($cab, 'destino'), 'registroANS', (string) $convenio->registro_ans);
        $this->no($cab, 'Padrao', self::VERSAO);

        $loteNo = $this->no($this->no($raiz, 'prestadorParaOperadora'), 'loteGuias');
        $this->no($loteNo, 'numeroLote', (string) $lote);
        $guiasNo = $this->no($loteNo, 'guiasTISS');
        $equipe = $this->equipe($businessId, array_values(array_unique(array_filter(array_map(fn ($g) => (int) $g['profissional_user_id'], $guias)))));
        foreach ($guias as $g) {
            $prof = $equipe[(int) $g['profissional_user_id']] ?? throw new DomainException("Guia {$g['numero']}: falta o conselho e a UF de quem atendeu. Complete em Equipe.");
            $n = $this->no($guiasNo, 'guiaConsulta');
            $c = $this->no($n, 'cabecalhoConsulta');
            $this->no($c, 'registroANS', (string) $convenio->registro_ans);
            $this->no($c, 'numeroGuiaPrestador', (string) $g['numero']);
            if (! empty($g['autorizacao'])) {
                $this->no($n, 'numeroGuiaOperadora', (string) $g['autorizacao']);
            }
            $b = $this->no($n, 'dadosBeneficiario');
            $this->no($b, 'numeroCarteira', (string) $g['carteira_aberta']);
            $this->no($b, 'atendimentoRN', 'N');
            $e = $this->no($n, 'contratadoExecutante');
            $this->no($e, 'codigoPrestadorNaOperadora', (string) $convenio->codigo_prestador);
            $this->no($e, 'CNES', (string) $convenio->cnes);
            $p = $this->no($n, 'profissionalExecutante');
            $this->no($p, 'nomeProfissional', trim($g['first_name'].' '.$g['last_name']));
            $this->no($p, 'conselhoProfissional', $prof['conselho']);
            $this->no($p, 'numeroConselhoProfissional', $prof['numero']);
            $this->no($p, 'UF', $prof['uf']);
            $this->no($p, 'CBOS', $prof['cbo']);
            $this->no($n, 'indicacaoAcidente', '9');
            $d = $this->no($n, 'dadosAtendimento');
            $this->no($d, 'regimeAtendimento', '01');
            $this->no($d, 'dataAtendimento', Carbon::parse($g['inicio'])->toDateString());
            $this->no($d, 'tipoConsulta', '1');
            $proc = $this->no($d, 'procedimento');
            $this->no($proc, 'codigoTabela', '22');
            $this->no($proc, 'codigoProcedimento', (string) $g['codigo_tuss']);
            $this->no($proc, 'valorProcedimento', number_format((float) $g['valor'], 2, '.', ''));
        }
        // MD5 do conteúdo dos campos em ISO-8859-1, sem as marcas e sem o próprio epílogo.
        $hash = md5(mb_convert_encoding($raiz->textContent, 'ISO-8859-1', 'UTF-8'));
        $this->no($this->no($raiz, 'epilogo'), 'hash', $hash);

        return ['xml' => (string) $x->saveXML(), 'hash' => $hash];
    }

    private function no(DOMElement $pai, string $nome, ?string $texto = null): DOMElement
    {
        $e = $pai->ownerDocument->createElementNS(self::NS, 'ans:'.$nome);
        if ($texto !== null) {
            $e->appendChild($pai->ownerDocument->createTextNode($texto));
        }
        $pai->appendChild($e);

        return $e;
    }

    /** @param  list<int>  $ids  @return array<int, array{conselho: string, numero: string, uf: string, cbo: string}> */
    private function equipe(int $businessId, array $ids): array
    {
        $out = [];
        foreach (DB::table('clinica_membros')->where('business_id', $businessId)->whereIn('user_id', $ids)->get() as $m) {
            $sigla = (string) (config('clinica.profissoes.'.$m->profissao.'.conselho') ?? '');
            $registro = class_exists(RegistroConselho::class)
                ? RegistroConselho::withoutGlobalScopes()->where('business_id', $businessId)->where('user_id', (int) $m->user_id)->where('conselho', $sigla)->first() // SUPERADMIN: filtro de empresa explícito.
                : null;
            $uf = self::UF[strtoupper((string) $registro?->uf)] ?? null;
            $numero = (string) $registro?->numero;
            if (isset(self::CONSELHOS[$sigla], self::CBO[$m->profissao]) && $uf !== null && $numero !== '') {
                $out[(int) $m->user_id] = ['conselho' => self::CONSELHOS[$sigla], 'numero' => $numero, 'uf' => $uf, 'cbo' => self::CBO[$m->profissao]];
            }
        }

        return $out;
    }
}
