<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Fiscal\Services\ConferenciaDoMesService;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Services\PacoteXmlContadorService;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Enviar p/ contabilidade" (UC-FNFE-94) — a gaveta do protótipo ligada à máquina que já existia.
 *
 * O pacote mensal de XML ao contador (US-NFE-073) só rodava pelo comando agendado
 * `nfe:enviar-xml-contador`. Este controller dá à tela as três portas do mesmo
 * `PacoteXmlContadorService`: o resumo (pré-checagem, conteúdo e histórico), o ZIP para baixar
 * e o envio por e-mail ao contador cadastrado em `/fiscal/config`. Nada é montado aqui: corte
 * de status, janela do mês e registro em `nfe_envios_contador` são os do serviço.
 *
 * Tier 0: a empresa é sempre a da sessão, passada explícita ao serviço e a cada consulta
 * (`nfe_contadores`, `nfe_envios_contador`, `nfe_certificados`).
 *
 * Quem vê o resumo: quem vê a lista de NF-e. Quem baixa ou envia: quem tem as ações de nota
 * (o pacote leva nome, CPF/CNPJ e endereço dos destinatários do mês inteiro para fora do sistema).
 */
class ContabilidadeController extends Controller
{
    /** Competências oferecidas na gaveta: o mês atual e os cinco anteriores. */
    public const MESES = 6;

    /** Mesmo conjunto de `PermissaoNfe::REENVIAR`, mais o superadmin. */
    public const PODE_ENVIAR = ['superadmin', 'nfebrasil.emit.manage', 'fiscal.nfe.acoes'];

    public function __construct(private readonly PacoteXmlContadorService $pacote, private readonly ConferenciaDoMesService $conferencia) {}

    /** GET /fiscal/contabilidade/resumo?competencia=AAAA-MM */
    public function resumo(Request $request): JsonResponse
    {
        $this->exigir(['superadmin', 'fiscal.nfe.view']);
        $businessId = $this->empresa();
        $competencia = $this->competencia($request);

        $conteudo = $this->pacote->resumo($businessId, $competencia);
        $contador = DB::table('nfe_contadores')->where('business_id', $businessId)->first(['nome', 'email']);
        $envios = DB::table('nfe_envios_contador')
            ->where('business_id', $businessId)
            ->orderByDesc('competencia')
            ->limit(self::MESES)
            ->get(['competencia', 'email', 'qtd_xml', 'bytes', 'status', 'enviado_em', 'updated_at']);
        $desta = $envios->firstWhere('competencia', $competencia);

        return response()->json([
            'competencia'  => $competencia,
            'competencias' => $this->competencias(),
            'contador'     => $contador ? ['nome' => (string) $contador->nome, 'email' => (string) $contador->email] : null,
            'validacoes'   => $this->validacoes($businessId, $conteudo, $contador !== null, $this->conferencia->numerosPulados($businessId, $competencia)),
            'conteudo'     => $conteudo,
            'historico'    => $envios->map(fn ($e) => [
                'competencia' => (string) $e->competencia,
                'periodo'     => $this->rotulo((string) $e->competencia),
                'email'       => (string) $e->email,
                'qtd'         => (int) $e->qtd_xml,
                'bytes'       => (int) $e->bytes,
                'status'      => (string) $e->status,
                'em'          => $this->dataCurta($e->enviado_em ?? $e->updated_at),
            ])->values(),
            'jaEnviadoEm'  => $desta && $desta->status === 'enviado' ? $this->dataCurta($desta->enviado_em) : null,
            'podeEnviar'   => $this->pode(self::PODE_ENVIAR),
        ]);
    }

    /** GET /fiscal/contabilidade/pacote?competencia=AAAA-MM — o ZIP para baixar. */
    public function pacote(Request $request): Response
    {
        $this->exigir(self::PODE_ENVIAR);
        $competencia = $this->competencia($request);

        $p = $this->pacote->montar($this->empresa(), $competencia);
        if ($p['zip'] === null) {
            return response()->json([
                'message' => $this->semNotas($this->rotulo($competencia)),
            ], 422);
        }

        return response()
            ->download($p['zip'], 'xml-contador-' . $competencia . '.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** GET /fiscal/contabilidade/relatorio?competencia=AAAA-MM — as notas do mês com o imposto de cada uma, em CSV. */
    public function relatorio(Request $request): Response
    {
        $this->exigir(self::PODE_ENVIAR);
        $competencia = $this->competencia($request);

        return response($this->conferencia->csv($this->empresa(), $competencia), 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="notas-' . $competencia . '.csv"',
        ]);
    }

    /** POST /fiscal/contabilidade/enviar {competencia, reenviar?} — e-mail ao contador cadastrado. */
    public function enviar(Request $request): JsonResponse
    {
        $this->exigir(self::PODE_ENVIAR);
        $competencia = $this->competencia($request);
        $mes = $this->rotulo($competencia);

        $status = $this->pacote->enviar($this->empresa(), $competencia, false, $request->boolean('reenviar'));

        return match ($status) {
            'enviado'      => response()->json(['status' => $status, 'message' => "Pacote de {$mes} enviado ao contador."]),
            'ja_enviado'   => response()->json(['status' => $status, 'message' => "O pacote de {$mes} já foi enviado. Confirme para enviar de novo."], 409),
            'sem_contador' => response()->json(['status' => $status, 'message' => 'Cadastre o contador em Fiscal › Configurações antes de enviar.'], 422),
            'sem_notas'    => response()->json(['status' => $status, 'message' => $this->semNotas($mes)], 422),
            default        => response()->json(['status' => $status, 'message' => 'O e-mail não saiu. A falha ficou no histórico; tente de novo.'], 502),
        };
    }

    /**
     * Pré-checagem do pacote, na ordem do protótipo: notas que entram, notas que ficam fora
     * (de teste e recusadas), certificado e contador. Só o "nada a enviar" bloqueia; o resto avisa.
     *
     * @param  array{nfe: int, nfce: int, canceladas: int, fora: int, teste: int}  $c
     * @param  list<array{modelo:string,serie:string,de:int,ate:int}>  $pulados
     * @return list<array{ok: bool|string, label: string, action?: string, goto?: string}>
     */
    protected function validacoes(int $businessId, array $c, bool $temContador, array $pulados = []): array
    {
        $autorizadas = $c['nfe'] + $c['nfce'];
        $v = [];

        $v[] = $autorizadas + $c['canceladas'] === 0
            ? ['ok' => false, 'label' => ($c['teste'] > 0 ? 'Nenhuma nota com valor fiscal no período' : 'Nenhuma nota autorizada ou cancelada no período') . ' — não há o que enviar']
            : ['ok' => true, 'label' => $this->plural($autorizadas, 'nota autorizada', 'notas autorizadas') . ' no período'
                . ($c['canceladas'] > 0 ? ' e ' . $this->plural($c['canceladas'], 'cancelada', 'canceladas') : '')];

        if ($c['teste'] > 0) {
            $v[] = ['ok' => 'warn', 'label' => $this->plural($c['teste'], 'nota de teste (homologação) — não entra', 'notas de teste (homologação) — não entram') . ' no pacote'];
        }

        if ($c['fora'] > 0) {
            $v[] = ['ok' => 'warn', 'label' => $this->plural($c['fora'], 'nota rejeitada ou sem resposta', 'notas rejeitadas ou sem resposta') . ' — não entram no pacote',
                'action' => 'Ver rejeitadas', 'goto' => '/fiscal/nfe?status=rejeitadas'];
        }

        foreach (array_slice($pulados, 0, 5) as $p) {
            $v[] = ['ok' => 'warn', 'label' => ($p['de'] === $p['ate'] ? "Número {$p['de']} pulado" : "Números {$p['de']} a {$p['ate']} pulados")
                . ' na série ' . $p['serie'] . ' de ' . ($p['modelo'] === '65' ? 'NFC-e' : 'NF-e') . '. Inutilize se não houver nota com ele',
                'action' => 'Inutilizar', 'goto' => '/fiscal/nfe?inutilizar=' . $p['modelo'] . '-' . $p['serie'] . '-' . $p['de'] . '-' . $p['ate']];
        }

        $cert = NfeCertificado::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->orderByDesc('valido_ate')
            ->first();
        if ($cert === null || $cert->valido_ate === null) {
            $v[] = ['ok' => 'warn', 'label' => 'Nenhum certificado A1 ativo — nenhuma nota nova é emitida até o cadastro',
                'action' => 'Configurar', 'goto' => '/fiscal/config'];
        } else {
            $dias = $cert->diasAteVencimento();
            $v[] = match (true) {
                $dias < 0   => ['ok' => 'warn', 'label' => 'Certificado A1 vencido há ' . abs($dias) . 'd — nada é emitido até a troca', 'action' => 'Renovar', 'goto' => '/fiscal/config'],
                $dias <= 60 => ['ok' => 'warn', 'label' => "Certificado A1 vence em {$dias}d — renovar antes do próximo fechamento", 'action' => 'Renovar', 'goto' => '/fiscal/config'],
                default     => ['ok' => true, 'label' => "Certificado A1 vigente ({$dias} dias)"],
            };
        }

        $v[] = $temContador
            ? ['ok' => true, 'label' => 'Contador cadastrado']
            : ['ok' => 'warn', 'label' => 'Nenhum contador cadastrado — o envio por e-mail precisa de um', 'action' => 'Cadastrar', 'goto' => '/fiscal/config'];

        return $v;
    }

    /** Competência pedida, ou o mês anterior (o fechamento que o contador espera). Fora da janela = 422. */
    protected function competencia(Request $request): string
    {
        $pedida = (string) $request->input('competencia', '');
        if ($pedida === '') {
            return now('America/Sao_Paulo')->subMonthNoOverflow()->format('Y-m');
        }
        abort_unless(in_array($pedida, array_column($this->competencias(), 'valor'), true), 422, 'Competência fora da janela.');

        return $pedida;
    }

    /** @return list<array{valor: string, rotulo: string}> */
    protected function competencias(): array
    {
        $mes = CarbonImmutable::now('America/Sao_Paulo')->startOfMonth();
        $lista = [];
        for ($i = 0; $i < self::MESES; $i++) {
            $valor = $mes->subMonthsNoOverflow($i)->format('Y-m');
            $lista[] = ['valor' => $valor, 'rotulo' => $this->rotulo($valor)];
        }

        return $lista;
    }

    protected function rotulo(string $competencia): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $competencia . '-01')->locale('pt_BR')->isoFormat('MMMM/YYYY');
    }

    protected function dataCurta(mixed $quando): ?string
    {
        return $quando ? CarbonImmutable::parse($quando)->format('d/m H:i') : null;
    }

    protected function semNotas(string $mes): string
    {
        return "Nenhuma nota autorizada ou cancelada, com valor fiscal, em {$mes}.";
    }

    protected function plural(int $n, string $um, string $varios): string
    {
        return $n . ' ' . ($n === 1 ? $um : $varios);
    }

    protected function empresa(): int
    {
        $businessId = (int) session('user.business_id');
        abort_if($businessId <= 0, 403);

        return $businessId;
    }

    /** @param list<string> $permissoes */
    protected function pode(array $permissoes): bool
    {
        $user = auth()->user();
        foreach ($permissoes as $p) {
            if ($user?->can($p)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $permissoes */
    protected function exigir(array $permissoes): void
    {
        abort_unless($this->pode($permissoes), 403, 'Sem permissão para o pacote da contabilidade.');
    }
}
