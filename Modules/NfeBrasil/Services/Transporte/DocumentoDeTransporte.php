<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Transporte;

use Closure;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Models\NfeTransporteEvento;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Support\AmbienteDoEmitente;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use NFePHP\Common\Certificate;
use NFePHP\CTe\Tools as ToolsCte;
use NFePHP\MDFe\Tools as ToolsMdfe;
use RuntimeException;

/**
 * O que o MDF-e e o CT-e têm em comum: numerar, assinar, enviar, gravar a resposta e registrar eventos
 * (US-FISCAL-029, ADR 0444).
 *
 * - Produção é travada: enquanto `fiscal.transporte_producao` for false, tudo vai para a homologação, na série
 *   {@see self::SERIE_DE_TESTE}, sem gastar a numeração da empresa.
 * - Sem resposta da SEFAZ, a chave e o XML ficam guardados. A próxima tentativa consulta a chave antes de
 *   reenviar o mesmo XML, para o documento não sair duas vezes.
 *
 * Multi-tenant (ADR 0093): todo método recebe a empresa e filtra por ela.
 *
 * @template TDocumento of NfeMdfe|NfeCte
 */
abstract class DocumentoDeTransporte
{
    public const SERIE_DE_TESTE = '800';

    private const EVENTO_ACEITO = ['135', '136', '155'];

    /** @param Closure|null $toolsFactory fn (string $configJson, array $certificado): ToolsMdfe|ToolsCte, para teste */
    public function __construct(protected readonly CertificadoService $certificados, protected readonly ?Closure $toolsFactory = null) {}

    /** @return 'mdfe'|'cte' */
    abstract protected function tipo(): string;

    abstract protected function nome(): string;

    /** @return class-string<TDocumento> */
    abstract protected function modelo(): string;

    /**
     * Monta o XML sem assinatura. Recusa com o motivo, em português, quando falta dado.
     *
     * @param TDocumento $doc
     */
    abstract protected function montar(NfeMdfe|NfeCte $doc): string;

    abstract protected function assinar(ToolsMdfe|ToolsCte $tools, string $xml): string;

    abstract protected function enviar(ToolsMdfe|ToolsCte $tools, string $assinado): string;

    abstract protected function novoTools(string $config, Certificate $certificado): ToolsMdfe|ToolsCte;

    abstract protected function protocolar(string $xml, string $resposta): string;

    abstract protected function desenhar(string $xml): string;

    abstract protected function horasParaCancelar(): int;

    /** @return array<string, string> */
    abstract protected function leiaute(): array;

    public static function producaoLiberada(): bool
    {
        return (bool) config('fiscal.transporte_producao', false);
    }

    public static function ambiente(int $businessId): int
    {
        return self::producaoLiberada() ? AmbienteDoEmitente::resolver($businessId) : 2;
    }

    /** @return TDocumento */
    public function transmitir(int $businessId, int $id): NfeMdfe|NfeCte
    {
        $resultado = Cache::lock("transporte:{$this->tipo()}:{$id}", 180)->get(fn () => $this->transmitirAgora($businessId, $id));
        if ($resultado === false) {
            throw new RuntimeException("Este {$this->nome()} já está sendo transmitido. Espere a resposta.");
        }

        return $resultado;
    }

    /** @return TDocumento */
    private function transmitirAgora(int $businessId, int $id): NfeMdfe|NfeCte
    {
        $doc = $this->achar($businessId, $id);
        if (! in_array($doc->status, ['rascunho', 'rejeitado'], true)) {
            throw new RuntimeException("Este {$this->nome()} está {$doc->status} e não pode ser transmitido de novo.");
        }

        $guardado = $doc->status === 'rascunho' && $doc->chave_44 !== null ? ArquivoFiscal::ler($doc->xml_path) : null;
        if ($guardado !== null) {
            $tools = $this->tools($businessId, $guardado, (int) $doc->ambiente);
            $resposta = $this->falar($doc, fn () => $tools->sefazConsultaChave((string) $doc->chave_44));
            $consulta = $this->lerProtocolo($resposta);
            if ($consulta['cstat'] === '100') {
                return $this->autorizar($doc, $guardado, $resposta, $consulta);
            }
            if ($consulta['cstat'] !== '217') { // 217 = não consta na base: aí sim pode reenviar
                throw new RuntimeException("A SEFAZ não confirmou a situação do {$this->nome()}: {$consulta['motivo']}");
            }
            $assinado = $guardado;
        } else {
            $this->reservarNumero($doc);
            $xml = $this->montar($doc);
            $tools = $this->tools($businessId, $xml, (int) $doc->ambiente);
            try {
                $assinado = $this->assinar($tools, $xml);
            } catch (\NFePHP\Common\Exception\ValidatorException $e) {
                throw new RuntimeException("O {$this->nome()} não passou na conferência do leiaute, e nada foi enviado: " . Str::limit($e->getMessage(), 300), 0, $e);
            }
            preg_match('/Id="(?:MDFe|CTe)(\d{44})"/', $assinado, $m);
            $caminho = "nfe-brasil/{$businessId}/transporte/{$this->tipo()}-{$doc->serie}-{$doc->numero}.xml";
            if (! isset($m[1]) || ! ArquivoFiscal::gravar($caminho, $assinado)) {
                throw new RuntimeException("Não foi possível guardar o XML do {$this->nome()}, e nada foi enviado. Tente de novo.");
            }
            $doc->forceFill(['chave_44' => $m[1], 'xml_path' => $caminho, 'status' => 'rascunho', 'cstat' => null, 'motivo' => null])->save();
        }

        $resposta = $this->falar($doc, fn () => $this->enviar($tools, $assinado));
        $lido = $this->lerProtocolo($resposta);
        if ($lido['cstat'] === '100') {
            return $this->autorizar($doc, $assinado, $resposta, $lido);
        }
        // Rejeitado não consome o documento: corrigido, ele sai com o mesmo número e outra chave.
        $doc->forceFill(['status' => 'rejeitado', 'chave_44' => null, 'cstat' => $lido['cstat'], 'motivo' => $lido['motivo']])->save();

        return $doc;
    }

    /** @return TDocumento */
    public function cancelar(int $businessId, int $id, string $justificativa, ?int $usuario = null): NfeMdfe|NfeCte
    {
        $doc = $this->autorizado($businessId, $id);
        $justificativa = trim((string) preg_replace('/\s+/', ' ', $justificativa));
        if (mb_strlen($justificativa) < 15) {
            throw new RuntimeException('Escreva o motivo do cancelamento com pelo menos 15 letras.');
        }
        $limite = $doc->emitido_em?->copy()->addHours($this->horasParaCancelar());
        if ($limite === null || $limite->isPast()) {
            throw new RuntimeException("O prazo para cancelar o {$this->nome()} é de {$this->horasParaCancelar()} horas depois da autorização, e já passou.");
        }
        $this->evento($doc, NfeTransporteEvento::CANCELAMENTO, 1, fn ($t) => $t->sefazCancela($doc->chave_44, $justificativa, $doc->protocolo), $usuario);
        $doc->forceFill(['status' => 'cancelado'])->save();

        return $doc;
    }

    /** O XML guardado: com o protocolo, quando autorizado. */
    public function xml(int $businessId, int $id): ?string
    {
        return ArquivoFiscal::ler($this->achar($businessId, $id)->xml_path);
    }

    /** DAMDFE ou DACTE do XML guardado. */
    public function pdf(int $businessId, int $id): ?string
    {
        $xml = $this->xml($businessId, $id);

        return $xml === null ? null : $this->desenhar($xml);
    }

    /** @return TDocumento */
    public function achar(int $businessId, int $id): NfeMdfe|NfeCte
    {
        /** @var TDocumento|null $doc */
        $doc = $this->modelo()::query()->where('business_id', $businessId)->find($id);

        return $doc ?? throw new RuntimeException("{$this->nome()} não encontrado nesta empresa.");
    }

    /** @return TDocumento */
    protected function autorizado(int $businessId, int $id): NfeMdfe|NfeCte
    {
        $doc = $this->achar($businessId, $id);
        if ($doc->status !== 'autorizado') {
            throw new RuntimeException("Só um {$this->nome()} autorizado aceita este pedido, e este está {$doc->status}.");
        }

        return $doc;
    }

    /**
     * Manda um evento e guarda o pedido, aceito ou não. Evento recusado vira erro com o motivo da SEFAZ.
     *
     * @param TDocumento $doc
     * @param Closure(ToolsMdfe|ToolsCte): string $pedido
     */
    protected function evento(NfeMdfe|NfeCte $doc, string $tipo, int $sequencia, Closure $pedido, ?int $usuario): NfeTransporteEvento
    {
        $tools = $this->tools((int) $doc->business_id, (string) ArquivoFiscal::ler($doc->xml_path), (int) $doc->ambiente);
        try {
            $resposta = $pedido($tools);
        } catch (\Throwable $e) {
            Log::warning('transporte.evento_sem_resposta', ['business_id' => $doc->business_id, 'documento' => $this->tipo(), 'id' => $doc->id, 'tipo' => $tipo, 'erro' => $e->getMessage()]);
            throw new RuntimeException('A SEFAZ não respondeu e nada mudou aqui. Tente de novo em alguns minutos.', 0, $e);
        }
        $lido = $this->lerResposta($resposta, 'infEvento');
        $aceito = in_array($lido['cstat'], self::EVENTO_ACEITO, true);
        $caminho = "nfe-brasil/{$doc->business_id}/transporte/{$this->tipo()}-{$doc->chave_44}-{$tipo}-{$sequencia}.xml";
        if ($aceito) {
            ArquivoFiscal::gravar($caminho, $this->comProtocolo((string) $tools->lastRequest, $resposta));
        }
        $evento = NfeTransporteEvento::create([
            'business_id' => $doc->business_id, 'documento' => $this->tipo(), 'documento_id' => $doc->id, 'tipo' => $tipo, 'sequencia' => $sequencia,
            'aceito' => $aceito, 'cstat' => $lido['cstat'], 'motivo' => $lido['motivo'], 'protocolo' => $lido['protocolo'],
            'xml_path' => $aceito ? $caminho : null, 'created_by' => $usuario,
        ]);
        if (! $aceito) {
            throw new RuntimeException("A SEFAZ recusou: {$lido['motivo']} ({$lido['cstat']})");
        }

        return $evento;
    }

    /** Código do município no IBGE, pelo estado e pelo nome. Sem acento e sem diferença de maiúscula. */
    protected function municipio(string $uf, string $nome): string
    {
        $sem = fn (?string $s): string => Str::lower(Str::ascii(trim((string) $s)));
        $codigo = DB::table('cidades')->where('uf', $uf)->whereNull('deleted_at')->whereNotNull('officeimpresso_codigo')
            ->where('descricao', 'like', mb_substr(trim($nome), 0, 1) . '%')->get(['descricao', 'officeimpresso_codigo'])
            ->first(fn ($c) => $sem($c->descricao) === $sem($nome))?->officeimpresso_codigo;

        return preg_match('/^\d{7}$/', (string) $codigo) === 1 ? (string) $codigo
            : throw new RuntimeException("O município {$nome}/{$uf} não foi encontrado na tabela do IBGE. Confira o nome.");
    }

    protected function responsavelTecnico(): ?object
    {
        $c = (array) config('nfebrasil.resp_tec', []);
        $cnpj = (string) preg_replace('/\D/', '', (string) ($c['cnpj'] ?? ''));

        return strlen($cnpj) !== 14 ? null : (object) ['CNPJ' => $cnpj, 'xContato' => (string) ($c['contato'] ?? ''), 'email' => (string) ($c['email'] ?? ''),
            'fone' => (string) preg_replace('/\D/', '', (string) ($c['fone'] ?? ''))];
    }

    /** @param array<int, mixed> $erros */
    protected static function errosDaMontagem(array $erros): string
    {
        return implode('; ', array_map(fn ($e) => is_array($e) ? (string) ($e['desc'] ?? json_encode($e)) : (string) $e, $erros));
    }

    /**
     * Quem emite é quem está no XML: a filial assina com o CNPJ dela.
     */
    private function tools(int $businessId, string $xml, int $ambiente): ToolsMdfe|ToolsCte
    {
        $dom = new DOMDocument();
        $emit = $xml !== '' && $dom->loadXML($xml, LIBXML_NONET) ? $dom->getElementsByTagName('emit')->item(0) : null;
        if (! $emit instanceof DOMElement) {
            throw new RuntimeException("O XML do {$this->nome()} não foi encontrado.");
        }
        $v = fn (string $tag): string => trim((string) $emit->getElementsByTagName($tag)->item(0)?->textContent);
        $config = (string) json_encode($this->leiaute() + ['atualizacao' => now()->format('Y-m-d H:i:s'), 'tpAmb' => $ambiente, 'razaosocial' => $v('xNome'),
            'cnpj' => $v('CNPJ'), 'siglaUF' => $v('UF')], JSON_UNESCAPED_UNICODE);
        $cert = $this->certificados->carregarParaSefaz($businessId);

        return $this->toolsFactory !== null ? ($this->toolsFactory)($config, $cert)
            : $this->novoTools($config, Certificate::readPfx($cert['pfx_binary'], $cert['senha']));
    }

    /** @param TDocumento $doc */
    private function reservarNumero(NfeMdfe|NfeCte $doc): void
    {
        DB::transaction(function () use ($doc) {
            DB::table('business')->where('id', $doc->business_id)->lockForUpdate()->value('id'); // um número por vez na empresa
            $ambiente = self::ambiente((int) $doc->business_id);
            $serie = $ambiente === 1 ? '1' : self::SERIE_DE_TESTE;
            $numero = $doc->numero !== null && $doc->serie === $serie ? $doc->numero
                : 1 + (int) DB::table($doc->getTable())->where('business_id', $doc->business_id)->where('serie', $serie)->max('numero');
            $doc->forceFill(['serie' => $serie, 'numero' => $numero, 'ambiente' => $ambiente])->save();
        });
    }

    /**
     * @param TDocumento $doc
     * @param Closure(): string $chamada
     */
    private function falar(NfeMdfe|NfeCte $doc, Closure $chamada): string
    {
        try {
            return $chamada();
        } catch (\Throwable $e) {
            $texto = 'A SEFAZ não respondeu. Transmita de novo: antes de reenviar, o sistema pergunta à SEFAZ se este documento já foi autorizado.';
            $doc->forceFill(['motivo' => $texto])->save();
            Log::warning('transporte.sem_resposta', ['business_id' => $doc->business_id, 'documento' => $this->tipo(), 'id' => $doc->id, 'erro' => $e->getMessage()]);
            throw new RuntimeException($texto, 0, $e);
        }
    }

    /**
     * @param TDocumento $doc
     * @param array{cstat: ?string, motivo: string, protocolo: ?string, em: ?string} $lido
     * @return TDocumento
     */
    private function autorizar(NfeMdfe|NfeCte $doc, string $assinado, string $resposta, array $lido): NfeMdfe|NfeCte
    {
        ArquivoFiscal::gravar((string) $doc->xml_path, $this->comProtocolo($assinado, $resposta));
        $doc->forceFill(['status' => 'autorizado', 'protocolo' => $lido['protocolo'], 'cstat' => $lido['cstat'], 'motivo' => $lido['motivo'],
            'emitido_em' => $lido['em'] !== null ? Carbon::parse($lido['em'])->setTimezone(config('app.timezone')) : now()])->save();

        return $doc;
    }

    /** A SEFAZ já aceitou: se a junção do protocolo falhar, fica o que foi enviado e o aviso no log. */
    private function comProtocolo(string $enviado, string $resposta): string
    {
        try {
            return $this->protocolar($enviado, $resposta);
        } catch (\Throwable $e) {
            Log::error('transporte.protocolo_nao_juntado', ['documento' => $this->tipo(), 'erro' => $e->getMessage()]);

            return $enviado;
        }
    }

    /** @return array{cstat: ?string, motivo: string, protocolo: ?string, em: ?string} */
    private function lerProtocolo(string $resposta): array
    {
        return $this->lerResposta($resposta, 'infProt');
    }

    /**
     * O resultado mora no grupo do protocolo ou do evento; sem ele, vale o da resposta inteira.
     *
     * @return array{cstat: ?string, motivo: string, protocolo: ?string, em: ?string}
     */
    private function lerResposta(string $resposta, string $grupo): array
    {
        $dom = new DOMDocument();
        if ($resposta === '' || ! @$dom->loadXML($resposta, LIBXML_NONET)) {
            throw new RuntimeException('A resposta da SEFAZ veio ilegível. Transmita de novo: o sistema confere antes de reenviar.');
        }
        $no = $dom->getElementsByTagName($grupo)->item(0) ?? $dom->documentElement;
        $v = fn (string $tag): ?string => $no instanceof DOMElement ? (trim((string) $no->getElementsByTagName($tag)->item(0)?->textContent) ?: null) : null;

        return ['cstat' => $v('cStat'), 'motivo' => $v('xMotivo') ?? 'sem motivo informado', 'protocolo' => $v('nProt'), 'em' => $v('dhRecbto')];
    }
}
