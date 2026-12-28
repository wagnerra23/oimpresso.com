<?php

namespace Modules\Connector\Http\Controllers\Api;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Util\OtelHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Connector\Services\DelphiVinculoService;
use Modules\Officeimpresso\Entities\Licenca_Computador;
use Modules\Connector\Http\Requests\StoreLicencaComputadorRequest;
use App\Business;
use Carbon\Carbon;


class LicencaComputadorController extends Controller
{

    /**
     * Processa os dados do cliente e do equipamento recebidos em um JSON.
     *
     * Aceita 2 formatos de body:
     *
     * 1. ARRAY (Services.RegistroSistema.pas — fluxo completo, traz CNPJ):
     *    [{NOME_TABELA:'EMPRESA', CNPJCPF:..., RAZAOSOCIAL:..., ...},
     *     {NOME_TABELA:'LICENCIAMENTO', HD:..., DESCRICAO:..., ...}]
     *
     * 2. FLAT (Services.LicencaThread.pas — fluxo rapido, SO o HD):
     *    {host, ip, serial_hd, sistema, versao}
     *    Sem CNPJ: resolve business via lookup do HD em licenca_computador.
     *
     * Response (contrato Delphi): STRING 'S;msg' ou 'N;motivo'.
     */
    public function ProcessaDadosCliente(Request $request)
    {
        // D9.a OTel — wrap rota crítica (Delphi WR Comercial chama on boot).
        return OtelHelper::spanBiz('connector.delphi.processa_dados_cliente', function () use ($request) {
            return $this->doProcessaDadosCliente($request);
        }, [
            'connector.endpoint' => 'processa-dados-cliente',
            'connector.payload_size' => strlen($request->getContent()),
        ]);
    }

    private function doProcessaDadosCliente(Request $request)
    {
        $dados = $request->json()->all();

        // Formato 1: array com NOME_TABELA (fluxo completo com CNPJ)
        if (is_array($dados) && ! empty($dados) && isset($dados[0])) {
            $dadosEmpresa = collect($dados)->firstWhere('NOME_TABELA', 'EMPRESA');
            $dadosLicenciamento = collect($dados)->firstWhere('NOME_TABELA', 'LICENCIAMENTO');

            if ($dadosEmpresa && $dadosLicenciamento) {
                return $this->processarComEmpresa($dadosEmpresa, $dadosLicenciamento, $request->user());
            }

            // Edge case: Delphi mandou array com LICENCIAMENTO mas SEM EMPRESA.
            // Acontece quando FrmPrincipal.CONECTAR.Connected=false ou EmpresaAtiva
            // nao setado no momento de GerarJsonRegistro. Resolvemos via lookup do HD
            // (mesma politica do body flat).
            if ($dadosLicenciamento && ! empty($dadosLicenciamento['HD'])) {
                $flat = [
                    'host'       => $dadosLicenciamento['DESCRICAO'] ?? null,
                    'ip'         => $dadosLicenciamento['IP_INTERNO'] ?? null,
                    'serial_hd'  => $dadosLicenciamento['HD'],
                    'sistema'    => $dadosLicenciamento['SISTEMA'] ?? null,
                    'versao'     => $dadosLicenciamento['VERSAO_EXE'] ?? null,
                ];
                return $this->processarApenasHd($dadosLicenciamento['HD'], $flat);
            }

            return response()->json(['error' => 'Dados de EMPRESA ou LICENCIAMENTO ausentes'], 400);
        }

        // Formato 2: flat com serial_hd (fluxo rapido sem CNPJ) — Services.LicencaThread.pas
        $flat = is_array($dados) ? array_change_key_case($dados, CASE_LOWER) : [];
        $hd = $flat['serial_hd'] ?? $flat['hd'] ?? null;

        if ($hd) {
            return $this->processarApenasHd($hd, $flat);
        }

        return response()->json(['error' => 'Dados de EMPRESA ou LICENCIAMENTO ausentes'], 400);
    }

    /**
     * Fluxo completo: cria/atualiza business + equipamento.
     *
     * Guard Tier 0 (ADR 0093), o mesmo de saveEquipamentoRota: o CNPJ vem do corpo, então só o dono do
     * negócio ou o usuário central do desktop grava. Vem antes do saveBusiness para não criar empresa.
     */
    private function processarComEmpresa(array $dadosEmpresa, array $dadosLicenciamento, ?\App\User $user)
    {
        $cnpj = $dadosEmpresa['CNPJCPF'] ?? null;
        $bizId = $cnpj ? Business::query()->where('cnpj', $cnpj)->value('id') : null;

        if (! app(DelphiVinculoService::class)->permite($user, $bizId === null ? null : (int) $bizId)) {
            Log::warning('[Connector] processa-dados-cliente negado: token sem vínculo com o negócio do CNPJ', [
                'user_id'          => $user?->id,
                'user_business_id' => $user?->business_id,
                'body_business_id' => $bizId,
            ]);

            return response('N;Acesso negado para este cliente', 200);
        }

        $business = $this->empresaDoCorpo($dadosEmpresa, $bizId === null);

        // Cadastro que falha não para o cliente: o desktop já recebia S; aqui, por acaso (propriedade
        // inexistente na resposta de erro). A falha está no log de saveBusiness.
        if (! $business instanceof Business) {
            return response('S;Cliente e equipamento liberados', 200);
        }

        if ($business->officeimpresso_bloqueado) {
            return response('N;Cliente bloqueado', 200);
        }

        $equipamento = $this->saveEquipamento(new Request($dadosLicenciamento), $business->id);

        // Decisão [W] 2026-12-28: a máquina que já trabalhava antes de a empresa ter cadastro entra liberada.
        if ($equipamento instanceof Licenca_Computador && $equipamento->wasRecentlyCreated
            && app(DelphiVinculoService::class)->jaTrabalhavaSemCadastro($user, $business, (string) $equipamento->hd)) {
            Licenca_Computador::whereKey($equipamento->id)->where('business_id', $business->id)->update(['bloqueado' => false]);
            $equipamento->bloqueado = false;
            Log::info('[Connector] máquina entrou liberada: já trabalhava antes do cadastro da empresa', [
                'business_id' => $business->id,
                'licenca_id'  => $equipamento->id,
            ]);
        }

        if ($equipamento->bloqueado) {
            $motivo = ! empty($equipamento->motivo) ? $equipamento->motivo : 'Motivo não informado';
            return response('N;' . $motivo, 200);
        }

        return response('S;Cliente e equipamento liberados', 200);
    }

    /** Empresa do CNPJ; se for nova, uma chamada por vez, para duas máquinas juntas não criarem duas empresas. */
    private function empresaDoCorpo(array $dadosEmpresa, bool $nova): mixed
    {
        $salvar = fn () => (new BusinessController())->saveBusiness(new Request($dadosEmpresa));

        if (! $nova) {
            return $salvar();
        }

        try {
            return Cache::lock('connector:empresa-nova:'.sha1((string) $dadosEmpresa['CNPJCPF']), 30)->block(10, $salvar);
        } catch (LockTimeoutException) {
            Log::warning('[Connector] cadastro de empresa nova esperou demais por outra chamada do mesmo CNPJ');

            return null;
        }
    }

    /**
     * Fluxo rapido: sem CNPJ no body, resolve business via HD.
     *
     * Um mesmo HD pode estar cadastrado em N businesses (ex: notebook de
     * suporte que acessa DBs de varios clientes). Sem CNPJ no body, NAO
     * da pra desambiguar qual business o Delphi esta atendendo naquela
     * chamada especifica.
     *
     * Politica adotada: **atualizar TODAS as linhas licenca_computador com
     * aquele HD**. "O HD pingou agora" -> todas as suas instancias sobem
     * pro topo do grid. Se qualquer uma estiver com business ou maquina
     * bloqueada, responde N com esse motivo (conservador — se uma das
     * empresas bloqueou o HD, o Delphi respeita).
     */
    private function processarApenasHd(string $hd, array $flat)
    {
        $equipamentos = Licenca_Computador::where('hd', $hd)->get();

        if ($equipamentos->isEmpty()) {
            return response('N;Maquina nao cadastrada. Contate o suporte.', 200);
        }

        // Se QUALQUER business deste HD esta bloqueado, recusa (conservador)
        $businessIds = $equipamentos->pluck('business_id')->filter()->unique();
        $bizBloqueada = \DB::table('business')
            ->whereIn('id', $businessIds)
            ->where('officeimpresso_bloqueado', 1)
            ->exists();
        if ($bizBloqueada) {
            return response('N;Cliente bloqueado', 200);
        }

        // Se qualquer maquina esta com bloqueado=1, recusa
        $bloqueada = $equipamentos->firstWhere('bloqueado', 1);
        if ($bloqueada) {
            $motivo = ! empty($bloqueada->motivo) ? $bloqueada->motivo : 'Motivo não informado';
            return response('N;' . $motivo, 200);
        }

        // Atualiza TODAS as linhas com aquele HD (1 UPDATE eficiente)
        $fields = array_filter([
            'hostname'      => $flat['host'] ?? null,
            'ip_interno'    => $flat['ip'] ?? null,
            'sistema'       => $flat['sistema'] ?? null,
            'versao_exe'    => $flat['versao'] ?? null,
        ], fn ($v) => ! empty($v));
        $fields['dt_ultimo_acesso'] = now();

        Licenca_Computador::where('hd', $hd)->update($fields);

        return response('S;Cliente e equipamento liberados', 200);
    }

    /**
     * Entrada HTTP de `POST salvar-equipamento/{business_id}` — guard Tier 0 (ADR 0093).
     *
     * Antes, qualquer token válido gravava `licenca_computador` no negócio da URL.
     * Medido em prod (licenca_log 2026-04-23→2026-09-30): o desktop autentica com
     * UM usuário central da WR (user_id=1, business_id=1) para 62 negócios, então
     * exigir `user.business_id == {business_id}` quebraria o fluxo. A regra aqui é:
     * passa o dono do negócio OU um usuário central listado em
     * `connector.delphi_master_user_ids`; o resto recebe `N;...` (formato Delphi).
     *
     * O caminho interno (processarComEmpresa → saveEquipamento) tem o mesmo guard, pelo CNPJ do corpo.
     */
    public function saveEquipamentoRota(Request $request, $business_id)
    {
        $user = $request->user();
        $bizId = (int) $business_id;
        $permitido = app(DelphiVinculoService::class)->permite($user, $bizId);

        if (! $permitido || ! Business::query()->whereKey($bizId)->exists()) {
            Log::warning('[Connector] salvar-equipamento negado: token sem vínculo com o negócio da URL', [
                'user_id'           => $user?->id,
                'user_business_id'  => $user?->business_id,
                'route_business_id' => $bizId,
            ]);

            return response('N;Acesso negado para este cliente', 403)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        if ((int) $user->business_id !== $bizId) {
            // Escrita cross-business legítima (usuário central WR) — fica auditada.
            Log::info('[Connector] salvar-equipamento por usuário central', [
                'user_id'           => $user->id,
                'route_business_id' => $bizId,
            ]);
        }

        return $this->saveEquipamento($request, $bizId);
    }

    /**
     * Processa o equipamento com base no cliente já cadastrado.
     */
    public function saveEquipamento(Request $request, $business_id)
    {                                                  
        $dadosLicenciamento = $request->all();

        try {
            // Verifica se o equipamento está cadastrado com base no HD
            $equipamento = Licenca_Computador::where('hd', $dadosLicenciamento['HD'])
                                             ->where('business_id', $business_id)  // Aqui deve buscar por usuário tbm
                                             ->where('user_win', $dadosLicenciamento['DESCRICAO'])   // USER_WIN
                                             ->first();

            if (!$equipamento) {
                // Se não estiver cadastrado, realiza o cadastro do novo equipamento
                $equipamento = new Licenca_Computador();
                $equipamento->business_id = $business_id;
                
                // Chave primaria de localização
                $equipamento->hd = $dadosLicenciamento['HD'] ?? null;
                $equipamento->user_win = $dadosLicenciamento['DESCRICAO'] ?? null;

                // Bloqueio do computador
                $equipamento->liberado = $dadosLicenciamento['LIBERADO'] ?? 'N';                
                $equipamento->motivo = $dadosLicenciamento['MOTIVO'] ?? null;
                $equipamento->bloqueado = true; // Sempre cadastra bloqueado
                
                
            }

            // $equipamento->tipo_de_acesso = $dadosLicenciamento['TIPODEACESSO'] ?? null;
            $equipamento->conexao = $dadosLicenciamento['CONEXAO'] ?? null;
            $equipamento->usuario = $dadosLicenciamento['USUARIO'] ?? null;
            // Segredo do desktop: só ECO na resposta, nunca gravado (ver salvarSemSegredosDoDesktop).
            $equipamento->setAttribute('senha', $dadosLicenciamento['SENHA'] ?? null);
            $equipamento->sistema_operacional = $dadosLicenciamento['SISTEMA_OPERACIONAL'] ?? null;
            $equipamento->ip_interno = $dadosLicenciamento['IP_INTERNO'] ?? null;
            $equipamento->antivirus = $dadosLicenciamento['ANTIVIRUS'] ?? null;
            $equipamento->pasta_instalacao = $dadosLicenciamento['PASTA_INSTALACAO'] ?? null;
            $equipamento->versao_exe = $dadosLicenciamento['VERSAO_EXE'] ?? null;
            $equipamento->versao_banco = $dadosLicenciamento['VERSAO_BANCO'] ?? null;
            $equipamento->dt_ultima_assistencia = $dadosLicenciamento['DT_ULTIMA_ASSISTENCIA'] ?? null;
            $equipamento->backup_automatico = $dadosLicenciamento['BACKUP_AUTOMATICO'] ?? null;
            $equipamento->paf = $dadosLicenciamento['PAF'] ?? null;
            $equipamento->processador = $dadosLicenciamento['PROCESSADOR'] ?? null;
            $equipamento->memoria = $dadosLicenciamento['MEMORIA'] ?? null;
            $equipamento->velocidade_conexao = $dadosLicenciamento['VELOCIDADE_CONEXAO'] ?? null;
            $equipamento->impressora_fiscal = $dadosLicenciamento['IMPRESSORA_FISCAL'] ?? null;
            $equipamento->leitor_barras = $dadosLicenciamento['LEITOR_BARRAS'] ?? null;
            $equipamento->gera_mensalidade = $dadosLicenciamento['GERA_MENSALIDADE'] ?? null;
            $equipamento->hostname = $dadosLicenciamento['HOSTNAME'] ?? null;
            $equipamento->dt_validade = $dadosLicenciamento['DT_VALIDADE'] ?? null;
            $equipamento->serial = $dadosLicenciamento['SERIAL'] ?? null;
            $equipamento->setAttribute('contra_senha', $dadosLicenciamento['CONTRA_SENHA'] ?? null);
            $equipamento->valor = $dadosLicenciamento['VALOR'] ?? null;
            $equipamento->caminho_banco = $dadosLicenciamento['CAMINHO_BANCO'] ?? null;
            
            // $equipamento->ativo = $dadosLicenciamento['ATIVO'] ?? null;

            $equipamento->descricao = $dadosLicenciamento['DESCRICAO'] ?? null;
            $equipamento->sistema = $dadosLicenciamento['SISTEMA'] ?? null;
            $equipamento->dt_cadastro = $dadosLicenciamento['DT_CADASTRO'] ?? now();

            $equipamento->updated_at = $dadosLicenciamento['DT_ALTERACAO'] ?? null;
            $equipamento->dt_ultimo_acesso = now();
            // $equipamento->codempresa = $dadosLicenciamento['CODEMPRESA'] ?? null;

            $this->salvarSemSegredosDoDesktop($equipamento);
            return $equipamento;

        } catch (\Exception $e) {
            Log::error('Erro ao processar o equipamento: ' . $e->getMessage());
            return response()->json(['error' => 'Erro ao processar o equipamento: ' . $e->getMessage()], 500);
        }
    }



    /**
     * Campos secretos que o desktop Delphi manda em LICENCIAMENTO e que o servidor
     * NÃO grava mais (Officeimpresso thread 02 · L2). As colunas seguem na tabela
     * até a thread 03 (D4) dropá-las por migration.
     */
    private const SEGREDOS_DO_DESKTOP = ['senha', 'contra_senha'];

    /**
     * Salva o equipamento SEM os segredos do desktop, preservando a resposta.
     *
     * Contrato Delphi (memory/reference/contrato-delphi-inviolavel.md): o
     * `salvar-equipamento/{business_id}` devolve o próprio model em JSON, e esse
     * JSON sempre ecoou `senha`/`contra_senha` do payload, nesta ordem de chaves.
     * Parar de gravar não pode mudar esse wire, então:
     *  1. tira os segredos do que vai pro banco — no INSERT a chave sai; no
     *     UPDATE volta ao valor já gravado (não fica dirty, a coluna não muda);
     *  2. salva;
     *  3. remonta os atributos na ordem de antes, com o eco do payload.
     * O model termina sincronizado (sem dirty), então um save posterior também
     * não grava o eco. De quebra o ActivityLog para de registrar a senha.
     */
    private function salvarSemSegredosDoDesktop(Licenca_Computador $equipamento): void
    {
        $comEco = $equipamento->getAttributes();
        $original = $equipamento->getOriginal();

        $paraGravar = $comEco;
        foreach (self::SEGREDOS_DO_DESKTOP as $campo) {
            if ($equipamento->exists && array_key_exists($campo, $original)) {
                $paraGravar[$campo] = $original[$campo];
            } else {
                unset($paraGravar[$campo]);
            }
        }

        $equipamento->setRawAttributes($paraGravar);
        $equipamento->save();

        $depois = $equipamento->getAttributes();
        $final = [];
        foreach ($comEco as $campo => $valor) {
            $final[$campo] = in_array($campo, self::SEGREDOS_DO_DESKTOP, true) || ! array_key_exists($campo, $depois)
                ? $valor
                : $depois[$campo];
        }
        foreach ($depois as $campo => $valor) {
            if (! array_key_exists($campo, $final)) {
                $final[$campo] = $valor;
            }
        }

        $equipamento->setRawAttributes($final, true);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $computadores = $this->doNegocioDoToken()->get();
        return response()->json($computadores, 200);
    }

    /**
     * Escopo Tier 0 (ADR 0093): só os equipamentos do negócio do token.
     *
     * A tabela `licenca_computador` não tem global scope de `business_id`, então
     * o escopo é explícito aqui. Sem usuário (ou usuário sem negócio) o escopo é
     * VAZIO — nunca `whereNull`, que casaria as linhas órfãs.
     *
     * Vale só para index/show/update/destroy. ProcessaDadosCliente/saveEquipamento
     * (os endpoints que o desktop Delphi chama) NÃO passam por aqui: o contrato
     * `S;…`/`N;…` deles fica intocado.
     */
    private function doNegocioDoToken()
    {
        $businessId = optional(auth()->user())->business_id;

        if (empty($businessId)) {
            return Licenca_Computador::whereRaw('1 = 0');
        }

        return Licenca_Computador::where('business_id', $businessId);
    }

    /**
     * Store a newly created resource in storage.
     *
     * D8.c Wave 17: validation extraída pra StoreLicencaComputadorRequest.
     */
    public function store(StoreLicencaComputadorRequest $request)
    {
        $validated = $request->validated();

        // Criação de um novo registro
        $computador = Licenca_Computador::create($validated);

        return response()->json($computador, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $computador = $this->doNegocioDoToken()->find($id);

        if (!$computador) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }

        return response()->json($computador, 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        // Escopo ANTES da validação: equipamento de outro negócio responde 404
        // igual ao inexistente, sem passar pelas regras unique/exists (que
        // vazariam a existência do id).
        $computador = $this->doNegocioDoToken()->find($id);

        if (!$computador) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }

        // Validação dos dados recebidos
        $validated = $request->validate([
            'business_id' => 'required|exists:business,id',
            'licenca_id' => 'required|exists:licenca,id',
            'hd' => 'required|unique:licenca_computador,hd,' . $id,
            'processador' => 'required',
            'memoria' => 'required',
            'versao_exe' => 'required',
            'bloqueado' => 'boolean',
        ]);

        // Não move o equipamento para outro negócio pela API.
        if ((int) $validated['business_id'] !== (int) $computador->business_id) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }

        // Atualizar os dados do computador
        $computador->update($validated);

        return response()->json($computador, 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $computador = $this->doNegocioDoToken()->find($id);

        if (!$computador) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }

        $computador->delete();

        return response()->json(['message' => 'Computador deletado com sucesso'], 200);
    }


}
