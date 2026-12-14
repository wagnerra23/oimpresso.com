<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\UsabilidadeEvento;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /usabilidade/eventos — recebe o lote do coletor de uso real
 * (resources/js/Lib/usabilidade/coletor.ts, enviado por navigator.sendBeacon).
 *
 * Contrato ZERO dado pessoal, aplicado AQUI (o navegador não é confiável):
 *  - cada evento tem exatamente as chaves da lista CHAVES; chave a mais (texto,
 *    nome, documento, valor…) recusa o lote INTEIRO com 422;
 *  - tarefa e tela só entram se estiverem em config('usabilidade.tarefas');
 *    não há campo de texto livre em lugar nenhum;
 *  - business_id, papel e hash de sessão vêm do SERVIDOR (sessão + usuário
 *    autenticado), nunca do corpo da requisição; user_id não é gravado.
 *
 * Chave desligada, usuário interno (superadmin/user_oimpresso — mesma regra da
 * ADR 0191 §5) ou sessão sem empresa: 204 sem gravar nada.
 */
class UsabilidadeEventoController extends Controller
{
    /** Chaves aceitas por evento — nenhuma outra. */
    private const CHAVES = [
        'tarefa', 'tela', 'resultado', 'duracao_ms', 'cliques', 'campos',
        'erros_validacao', 'erros_console', 'v',
    ];

    private const CONTADORES = ['cliques', 'campos', 'erros_validacao', 'erros_console'];

    private const MAX_CONTADOR = 100_000;

    public function store(Request $request): Response
    {
        if (! config('usabilidade.telemetria.ligada')) {
            return response()->noContent();
        }

        $user = $request->user();
        $businessId = (int) $request->session()->get('user.business_id');
        if (! $user || $businessId <= 0) {
            return response()->noContent();
        }
        if (in_array($user->user_type ?? null, ['superadmin', 'user_oimpresso'], true)) {
            return response()->noContent();
        }

        $bruto = $request->input('lote');
        if (! is_string($bruto) || $bruto === '' || strlen($bruto) > (int) config('usabilidade.telemetria.max_bytes_lote', 16384)) {
            return response('lote ausente ou grande demais', 422);
        }

        $lote = json_decode($bruto, true);
        if (! is_array($lote) || ! array_is_list($lote) || $lote === []
            || count($lote) > (int) config('usabilidade.telemetria.max_eventos_por_lote', 50)) {
            return response('lote inválido', 422);
        }

        $linhas = [];
        foreach ($lote as $evento) {
            $linha = $this->validarEvento($evento);
            if ($linha === null) {
                // Recusa o lote inteiro: um evento fora do contrato pode ser um
                // coletor adulterado tentando contrabandear texto.
                return response('evento fora do contrato', 422);
            }
            $linhas[] = $linha;
        }

        $papel = $this->papel($user);
        $sessao = $this->hashSessao($request);
        $agora = now();

        foreach ($linhas as &$linha) {
            $linha['business_id'] = $businessId;
            $linha['papel'] = $papel;
            $linha['sessao_hash'] = $sessao;
            $linha['created_at'] = $agora;
        }
        unset($linha);

        try {
            UsabilidadeEvento::insert($linhas);
        } catch (Throwable $e) {
            // Medição nunca derruba nada: o navegador ignora a resposta do beacon.
            Log::warning('usabilidade: lote não gravado', ['erro' => $e->getMessage()]);
        }

        return response()->noContent();
    }

    /** @return array<string, int|string>|null */
    private function validarEvento(mixed $evento): ?array
    {
        if (! is_array($evento) || array_is_list($evento)) {
            return null;
        }
        $chaves = array_keys($evento);
        sort($chaves);
        $esperadas = self::CHAVES;
        sort($esperadas);
        if ($chaves !== $esperadas) {
            return null;
        }

        $tarefas = (array) config('usabilidade.tarefas', []);
        $tarefa = $evento['tarefa'];
        $tela = $evento['tela'];
        if (! is_string($tarefa) || ! isset($tarefas[$tarefa])) {
            return null;
        }
        if (! is_string($tela) || ! in_array($tela, (array) $tarefas[$tarefa], true)) {
            return null;
        }
        if (! in_array($evento['resultado'], [UsabilidadeEvento::CONCLUIU, UsabilidadeEvento::ABANDONOU], true)) {
            return null;
        }

        $duracao = $evento['duracao_ms'];
        if (! is_int($duracao) || $duracao < 0 || $duracao > (int) config('usabilidade.telemetria.max_duracao_ms', 3_600_000)) {
            return null;
        }
        foreach (self::CONTADORES as $c) {
            if (! is_int($evento[$c]) || $evento[$c] < 0 || $evento[$c] > self::MAX_CONTADOR) {
                return null;
            }
        }
        if (! is_int($evento['v']) || $evento['v'] < 1 || $evento['v'] > 1000) {
            return null;
        }

        return [
            'tarefa'          => $tarefa,
            'tela'            => $tela,
            'resultado'       => $evento['resultado'],
            'duracao_ms'      => $duracao,
            'cliques'         => $evento['cliques'],
            'campos'          => $evento['campos'],
            'erros_validacao' => $evento['erros_validacao'],
            'erros_console'   => $evento['erros_console'],
            'versao_coletor'  => $evento['v'],
        ];
    }

    /** Nome do papel sem o sufixo "#<empresa>" do UltimatePOS. Nunca o nome da pessoa. */
    private function papel(object $user): ?string
    {
        try {
            if (! method_exists($user, 'getRoleNames')) {
                return null;
            }
            $nome = (string) ($user->getRoleNames()->first() ?? '');
        } catch (Throwable) {
            return null;
        }
        $nome = trim((string) preg_replace('/#\d+$/', '', $nome));

        return $nome === '' ? null : mb_substr($nome, 0, 60);
    }

    /** 12 hex de HMAC(id da sessão + dia): agrupa a sessão no dia e troca no dia seguinte. */
    private function hashSessao(Request $request): string
    {
        $base = $request->session()->getId().'|'.now()->format('Y-m-d');

        return substr(hash_hmac('sha256', $base, (string) config('app.key')), 0, 12);
    }
}
