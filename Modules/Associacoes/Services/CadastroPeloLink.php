<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Contracts\Atendimento\AvisaClienteWhatsappSigiloso;
use App\Contracts\Atendimento\EnviaConviteWhatsappSigiloso;
use App\Services\Pessoa\CelularDoContato;
use App\Utils\ContactUtil;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Jobs\ProcessarCadastroPeloLink;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;

/**
 * Cadastro em 30 segundos pelo link ou QR da associação (E1-01/E1-02 · ADR 0478).
 *
 * A associação imprime o QR (ou manda o link); a pessoa abre no celular, escreve nome, celular e
 * cidade, lê e marca os aceites e envia. A tela responde "Recebemos" e o resto chega no WhatsApp.
 *
 * Regras:
 *  - o código é da associação e só abre em associação `ativa`, sem empresa própria (as associadas
 *    de quem tem empresa são cadastradas lá) e com o pacote ligado. Código ruim = mesmo estado vazio;
 *  - o aceite `associada` é obrigatório; os outros são opcionais, um por finalidade, na versão
 *    vigente da config — nunca do corpo do request (mesmo desenho do cadastro pela diretoria);
 *  - privacidade (LGPD — pertencer à associação é dado de saúde): o POST só valida e ENFILEIRA
 *    ({@see ProcessarCadastroPeloLink}) e responde SEMPRE {@see self::RECEBIDO} com o primeiro nome
 *    digitado — o mesmo status, corpo e custo para celular novo, ficha existente ou associada antiga.
 *    Nada de PIN, link ou nome da ficha na tela, nas props ou no JSON;
 *  - o trabalho ({@see self::processar()}), no job, por caso:
 *      · ficha que já é associada: o link + PIN da área vão pelo WhatsApp DA FICHA (posse do número);
 *      · todo o resto — número novo (nenhum contato: nome, cidade e celular cifrados no pedido; o link vai
 *        ao número pelo EnviaConviteWhatsappSigiloso; 5/hora por IP e 100/dia por associação) ou ficha
 *        que existe e NÃO é associada (nada muda nela) — vira um pedido pendente
 *        (`assoc_cadastros_pendentes`) e o WhatsApp do número recebe o link para confirmar + PIN. A
 *        associada e os aceites nascem só quando a dona do número confirma com o PIN
 *        ({@see self::confirmar()}) e marca os aceites ela mesma: um fluxo só, com prova de posse;
 *      · sem canal de WhatsApp: o pedido fica pendente e a associação cadastra pela tela de
 *        associadas (cadastro pela diretoria) quando a pessoa a procurar;
 *  - limite, busca e criação sob um lock por empresa + número canônico (duas chamadas juntas não
 *    criam dois contatos nem dois pedidos);
 *  - limite por empresa + celular nacional: 1 a cada 10 min e 3 por dia (a resposta continua a
 *    mesma); link vivo emitido há menos de 10 min não é reemitido nem revogado;
 *  - o PIN só vai no envio: a conversa gravada (Caixa Unificada) guarda "PIN ••••"
 *    ({@see AvisaClienteWhatsappSigiloso}). Sem canal, nada é emitido: a associada fica na lista e a
 *    associação entrega o acesso pelo botão "Área" (PortalLinkController).
 */
final class CadastroPeloLink
{
    public const CANAL = 'link';

    /** A única resposta do POST público, em todos os casos. */
    public const RECEBIDO = 'recebido';

    /** Resposta da confirmação com PIN (depois da prova de posse). */
    public const CONFIRMADO = 'confirmado';

    public const TEXTO_ACESSO = 'Olá! Este é o acesso à sua área de associada na %s: %s · PIN %s. Se não foi você quem pediu, avise a associação.';

    public const TEXTO_CONFIRMAR = 'Olá! Pediram para este número entrar na %s. Se foi você, confirme em %s com o PIN %s. Se não foi, ignore: nada foi feito.';

    public const MASCARA_PIN = '••••';

    public const JANELA_MINUTOS = 10;

    public const MAX_POR_DIA = 3;

    public const VALIDADE_CONFIRMACAO_HORAS = 48;

    public const MAX_PIN_ERRADO = 5;

    public const TRAVA_MINUTOS = 30;

    /** Na 3ª trava de 30 min o pedido é invalidado (precisa de um cadastro novo). */
    public const MAX_BLOQUEIOS = 3;

    public const NOVOS_POR_IP_HORA = 5;

    public const NOVOS_POR_ASSOCIACAO_DIA = 100;

    /** Evento no histórico da associação quando a cota diária de números novos estoura (O3). */
    public const EVENTO_LIMITE = 'cadastro_limite_diario';

    public function __construct(
        private readonly Consentimentos $consentimentos,
        private readonly AssociacoesAcesso $acesso,
        private readonly CelularDoContato $celulares,
        private readonly ContactUtil $contatos,
    ) {}

    /**
     * Chave do número nos pedidos, nos limites e no lock: HMAC-SHA256 do celular canônico com a
     * chave do app (o sha256 puro de um celular sai por força bruta em minutos).
     */
    public static function hashDoCelular(string $nacional): string
    {
        return hash_hmac('sha256', $nacional, (string) config('app.key'));
    }

    /** Código público da associação; gera na primeira vez e depois devolve sempre o mesmo. */
    public function codigo(Associacao $a): string
    {
        $atual = (string) DB::table('assoc_associacoes')->where('business_id', $a->business_id)->where('id', $a->id)->value('cadastro_codigo');

        return $atual !== '' ? $atual : $this->novoCodigo($a);
    }

    /** Troca o código: o cartaz e o link antigos deixam de abrir. */
    public function novoCodigo(Associacao $a): string
    {
        do {
            $codigo = Str::lower(Str::random(10));
        } while (! preg_match('/^[a-z0-9]{10}$/', $codigo) || DB::table('assoc_associacoes')->where('cadastro_codigo', $codigo)->exists());
        DB::table('assoc_associacoes')->where('business_id', $a->business_id)->where('id', $a->id)->update(['cadastro_codigo' => $codigo, 'updated_at' => now()]);

        return $codigo;
    }

    public function url(string $codigo): string
    {
        return $this->base().'/associacoes/entrar/'.$codigo;
    }

    public function urlConfirmar(string $token): string
    {
        return $this->base().'/associacoes/confirmar/'.$token;
    }

    /** Associação do código, se ela pode receber cadastro agora; senão null (mesmo estado vazio). */
    public function associacaoDoCodigo(string $codigo): ?Associacao
    {
        if (preg_match('/^[a-z0-9]{8,16}$/', $codigo) !== 1) {
            return null;
        }
        // SUPERADMIN: rota pública sem sessão — a empresa é a da própria linha do código.
        $a = Associacao::withoutGlobalScopes()->where('cadastro_codigo', $codigo)->first();

        return $this->recebe($a) ? $a : null;
    }
    /**
     * O POST público: valida e enfileira. Nada além disso acontece na requisição.
     *
     * @param  array{nome: string, celular: string, cidade?: string|null, aceites: array<string, bool>}  $d
     * @return array{situacao: string, primeiro_nome: string}  sempre `recebido`
     */
    public function cadastrar(Associacao $a, array $d, ?string $ip = null): array
    {
        $nome = trim(preg_replace('/\s+/', ' ', $d['nome']) ?? '');
        $celular = CelularDoContato::soNumeros($d['celular']);
        $cidade = trim((string) ($d['cidade'] ?? ''));
        if (mb_strlen($nome) < 3 || ! str_contains($nome, ' ')) {
            throw ValidationException::withMessages(['nome' => 'Escreva o seu nome e sobrenome.']);
        }
        if (strlen($celular) < 10 || strlen($celular) > 13 || CelularDoContato::nacional($celular) === '') {
            throw ValidationException::withMessages(['celular' => 'Confira o celular: DDD e número, como 48 99999-0000.']);
        }
        if (! ($d['aceites'][Consentimentos::ASSOCIADA] ?? false)) {
            throw ValidationException::withMessages(['aceites' => 'Para fazer parte da associação, marque o primeiro aceite.']);
        }
        $aceites = [];
        foreach ($this->consentimentos->finalidades() as $f) {
            $aceites[$f] = filter_var($d['aceites'][$f] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        // Depois da resposta: nem o tempo nem um erro do trabalho chegam a quem digitou, qualquer que
        // seja a fila (com `sync`, rodaria dentro da requisição e o tempo diria o caso).
        ProcessarCadastroPeloLink::dispatch((int) $a->business_id, (int) $a->id, $nome, $celular, $cidade, $aceites, $ip)->afterResponse();

        return ['situacao' => self::RECEBIDO, 'primeiro_nome' => (string) Str::of($nome)->before(' ')];
    }

    /**
     * O trabalho do cadastro, no job. Devolve o desfecho só para log/teste — nunca vai à pessoa.
     *
     * @param  array<string, bool>  $aceites
     * @return string acesso | confirmacao | pendente_sem_envio | sem_envio | limitado | ocupado | ignorado
     */
    public function processar(int $biz, int $associacaoId, string $nome, string $celular, string $cidade, array $aceites, ?string $ip = null): string
    {
        // SUPERADMIN: job sem sessão — empresa e associação explícitas.
        $a = Associacao::withoutGlobalScopes()->where('business_id', $biz)->whereKey($associacaoId)->first();
        $nacional = CelularDoContato::canonico($celular);
        if ($a === null || ! $this->recebe($a) || $nacional === '') {
            return 'ignorado';
        }
        // Um número por vez: limite, busca e criação no mesmo lock (duas chamadas juntas não criam
        // dois contatos nem dois pedidos).
        try {
            return Cache::lock(self::chaveDoLock($biz, self::hashDoCelular($nacional)), 30)
                ->block(10, function () use ($a, $biz, $nacional, $nome, $celular, $cidade, $ip): string {
                    if (! $this->dentroDoLimite($biz, $nacional)) {
                        return 'limitado';
                    }
                    $contato = $this->celulares->contatoPorCelular($biz, $celular);
                    if ($contato === null) {
                        // Número novo: NÃO vira contato antes do PIN. Limite também por IP e por
                        // associação (estourou: a resposta é a mesma, nada é enviado).
                        if (! $this->dentroDoLimiteDeNumerosNovos($a, $ip)) {
                            return 'limitado';
                        }

                        return $this->pedirConfirmacaoDeNumeroNovo($a, $nacional, $nome, $cidade) ? 'confirmacao' : 'pendente_sem_envio';
                    }
                    // SUPERADMIN: empresa explícita; quem já é associada não é cadastrada de novo.
                    $associada = Associada::withoutGlobalScopes()->where('business_id', $biz)->where('contact_id', $contato)->latest('id')->first();
                    if ($associada !== null) {
                        return $this->entregarAcesso($a, $associada) ? 'acesso' : 'sem_envio';
                    }

                    return $this->pedirConfirmacao($a, $contato, $nacional) ? 'confirmacao' : 'pendente_sem_envio';
                });
        } catch (LockTimeoutException) {
            return 'ocupado';
        }
    }

    /**
     * Quem pediu para entrar e ainda não confirmou, para a associação falar com a pessoa quando o WhatsApp não
     * chegou. Some sozinho quando o pedido vence, é confirmado ou a pessoa entra por outro caminho.
     *
     * @return list<array{id: int, nome: string, celular: string, cidade: string, pediu_em: string, vale_ate: string}>
     */
    public function aguardando(Associacao $a): array
    {
        $biz = (int) $a->business_id;
        $pedidos = DB::table('assoc_cadastros_pendentes as p')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'p.contact_id')->where('c.business_id', $biz))
            ->where('p.business_id', $biz)->where('p.associacao_id', (int) $a->id)->whereNull('p.confirmado_em')->where('p.expires_at', '>', now())
            ->whereNotExists(fn ($q) => $q->from('assoc_associadas as x')->whereColumn('x.contact_id', 'p.contact_id')->where('x.business_id', $biz)->where('x.situacao', 'ativa'))
            ->orderByDesc('p.id')->limit(200)->get(['p.id', 'p.celular_hash', 'p.contact_id', 'p.nome_cifrado', 'p.celular_cifrado', 'p.cidade_cifrada', 'p.created_at', 'p.expires_at', 'c.name', 'c.mobile', 'c.city']);
        $claro = function (?string $v): string {
            try {
                return $v === null ? '' : \Illuminate\Support\Facades\Crypt::decryptString($v);
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                return '';
            }
        };

        // A pessoa que tentou três vezes é uma linha só: a do pedido mais novo.
        return $pedidos->unique(fn ($p) => $p->celular_hash ?? 'c'.$p->contact_id)->map(fn ($p) => [
            'id' => (int) $p->id,
            'nome' => $claro($p->nome_cifrado) ?: (string) $p->name,
            'celular' => $claro($p->celular_cifrado) ?: (string) $p->mobile,
            'cidade' => $claro($p->cidade_cifrada) ?: (string) $p->city,
            'pediu_em' => \Illuminate\Support\Carbon::parse((string) $p->created_at)->format('d/m H:i'),
            'vale_ate' => \Illuminate\Support\Carbon::parse((string) $p->expires_at)->format('d/m H:i'),
        ])->values()->all();
    }

    /**
     * Pedido pendente válido do link de confirmação, com a associação; senão null (mesmo estado vazio).
     *
     * @return array{pendente: \stdClass, associacao: Associacao}|null
     */
    public function pendenteDoToken(string $token): ?array
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        /** @var \stdClass|null $p */
        $p = DB::table('assoc_cadastros_pendentes')->where('token_hash', hash('sha256', $token))
            ->whereNull('confirmado_em')->where('expires_at', '>', now())->first();
        if ($p === null) {
            return null;
        }
        // SUPERADMIN: rota pública — a empresa é a da própria linha do pedido.
        $a = Associacao::withoutGlobalScopes()->where('business_id', (int) $p->business_id)->whereKey((int) $p->associacao_id)->first();

        return $a !== null && $this->recebe($a) ? ['pendente' => $p, 'associacao' => $a] : null;
    }

    /**
     * A dona do número confirma com o PIN e marca os aceites: só agora nasce a associada.
     *
     * @param  array<string, bool>  $aceites
     */
    public function confirmar(string $token, string $pin, array $aceites): string
    {
        $achado = $this->pendenteDoToken($token);
        abort_if($achado === null, 404);
        $p = $achado['pendente'];
        $a = $achado['associacao'];
        if (! ($aceites[Consentimentos::ASSOCIADA] ?? false)) {
            throw ValidationException::withMessages(['aceites' => 'Para fazer parte da associação, marque o primeiro aceite.']);
        }
        // Trava, conferência do PIN e contagem de erros na MESMA transação, com a linha travada
        // (padrão do PortalAssociadaService::conferirPin): dois POSTs juntos não ganham tentativa extra.
        $conferido = DB::transaction(function () use ($p, $pin): string {
            $linha = DB::table('assoc_cadastros_pendentes')->where('id', $p->id)->lockForUpdate()->first();
            if ($linha === null || $linha->confirmado_em !== null || now()->gte((string) $linha->expires_at)) {
                return 'sumiu';
            }
            if ($linha->travado_ate !== null && now()->lt((string) $linha->travado_ate)) {
                return 'travado';
            }
            if (Hash::check($pin, (string) $linha->pin_hash)) {
                return 'ok';
            }
            $erros = (int) $linha->tentativas + 1;
            if ($erros < self::MAX_PIN_ERRADO) {
                DB::table('assoc_cadastros_pendentes')->where('id', $p->id)->update(['tentativas' => $erros, 'updated_at' => now()]);

                return 'errado';
            }
            // Trava de 30 min; na 3ª trava o pedido morre (precisa de um cadastro novo).
            $bloqueios = (int) $linha->bloqueios + 1;
            DB::table('assoc_cadastros_pendentes')->where('id', $p->id)->update($bloqueios >= self::MAX_BLOQUEIOS
                ? ['tentativas' => 0, 'bloqueios' => $bloqueios, 'expires_at' => now(), 'updated_at' => now()]
                : ['tentativas' => 0, 'bloqueios' => $bloqueios, 'travado_ate' => now()->addMinutes(self::TRAVA_MINUTOS), 'updated_at' => now()]);

            return $bloqueios >= self::MAX_BLOQUEIOS ? 'invalidado' : 'travado';
        });
        abort_if($conferido === 'sumiu', 404);
        if ($conferido === 'invalidado') {
            throw ValidationException::withMessages(['pin' => 'Este link deixou de valer depois de muitas tentativas. Faça o cadastro de novo pelo link da associação.']);
        }
        if ($conferido === 'travado') {
            throw ValidationException::withMessages(['pin' => 'Muitas tentativas. Tente de novo em '.self::TRAVA_MINUTOS.' minutos.']);
        }
        if ($conferido === 'errado') {
            throw ValidationException::withMessages(['pin' => 'O PIN não confere. Use o que chegou no WhatsApp.']);
        }

        // A criação (contato + associada) corre no MESMO lock do número que o processar() usa: dois
        // pedidos do mesmo número confirmados juntos não criam dois contatos nem duas associadas.
        $biz = (int) $p->business_id;
        $chave = $p->celular_hash !== null ? (string) $p->celular_hash : self::hashDoCelular($this->celularCanonicoDoContato($biz, (int) $p->contact_id));
        try {
            $associada = Cache::lock(self::chaveDoLock($biz, $chave), 30)->block(10, fn (): Associada => DB::transaction(function () use ($p, $a, $aceites, $biz, $chave): Associada {
                $linha = DB::table('assoc_cadastros_pendentes')->where('id', $p->id)->lockForUpdate()->first();
                abort_if($linha === null || $linha->confirmado_em !== null || now()->gte((string) $linha->expires_at), 404);
                $contato = $linha->contact_id !== null ? (int) $linha->contact_id : $this->contatoDoPedido($biz, $linha);
                // SUPERADMIN: empresa da linha do pedido, explícita.
                $associada = Associada::withoutGlobalScopes()->where('business_id', $biz)->where('contact_id', $contato)->latest('id')->first()
                    ?? $this->criarAssociada($a, $contato, $aceites);
                DB::table('assoc_cadastros_pendentes')->where('id', $p->id)->update([
                    'confirmado_em' => now(), 'associada_id' => (int) $associada->id, 'contact_id' => $contato,
                    // O dado cifrado do número novo já virou o contato: não fica guardado à toa.
                    'celular_cifrado' => null, 'nome_cifrado' => null, 'cidade_cifrada' => null, 'updated_at' => now(),
                ]);
                // Os outros pedidos vivos do mesmo número deixam de valer (o número já entrou).
                DB::table('assoc_cadastros_pendentes')->where('business_id', $biz)->where('id', '!=', (int) $p->id)
                    ->where(fn ($q) => $q->where('celular_hash', $chave)->orWhere('contact_id', $contato))
                    ->whereNull('confirmado_em')->where('expires_at', '>', now())
                    ->update(['expires_at' => now(), 'celular_cifrado' => null, 'nome_cifrado' => null, 'cidade_cifrada' => null, 'updated_at' => now()]);

                return $associada;
            }));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['pin' => 'Estamos confirmando este número. Tente de novo em alguns segundos.']);
        }
        $this->entregarAcesso($a, $associada);

        return self::CONFIRMADO;
    }
    /**
     * Número novo confirmado com o PIN: o contato nasce agora, com o nome, a cidade e o celular do
     * pedido confirmado (se alguém criou o contato nesse meio tempo, usa o que já existe).
     */
    private function contatoDoPedido(int $biz, \stdClass $linha): int
    {
        $celular = Crypt::decryptString((string) $linha->celular_cifrado);
        $existente = $this->celulares->contatoPorCelular($biz, $celular);
        if ($existente !== null) {
            return $existente;
        }

        return $this->criarContato($biz, Crypt::decryptString((string) $linha->nome_cifrado), $celular,
            $linha->cidade_cifrada !== null ? Crypt::decryptString((string) $linha->cidade_cifrada) : '');
    }

    /**
     * Número novo: 5 por hora por IP e 100 por dia por associação. Incrementa e compara (o contador
     * sobe antes da conferência: duas chamadas juntas não passam as duas no último lugar). Tentativa
     * barrada pelo IP não gasta a cota da associação. Quando a associação estoura, ela fica sabendo
     * (registro no histórico da associação + log), uma vez por dia.
     */
    private function dentroDoLimiteDeNumerosNovos(Associacao $a, ?string $ip): bool
    {
        $biz = (int) $a->business_id;
        if (RateLimiter::hit(self::chaveDoIp($biz, $ip), 3600) > self::NOVOS_POR_IP_HORA) {
            return false;
        }
        $doDia = RateLimiter::hit(self::chaveDaAssociacao($a), 86400);
        if ($doDia <= self::NOVOS_POR_ASSOCIACAO_DIA) {
            return true;
        }
        if ($doDia === self::NOVOS_POR_ASSOCIACAO_DIA + 1) {
            Log::warning('[associacoes.cadastro] limite diário de números novos atingido', ['business_id' => $biz, 'associacao_id' => (int) $a->id, 'limite' => self::NOVOS_POR_ASSOCIACAO_DIA]);
            activity('associacoes')->performedOn($a)->event(self::EVENTO_LIMITE)->withProperties(['business_id' => $biz, 'limite' => self::NOVOS_POR_ASSOCIACAO_DIA])
                ->log('Cadastro pelo link: o limite de '.self::NOVOS_POR_ASSOCIACAO_DIA.' números novos por dia foi atingido; os próximos pedidos de hoje não recebem o link. Confira se o cartaz não está sendo usado por robô.');
        }

        return false;
    }

    /** Chave do limite por IP (o IP não fica legível no cache). */
    public static function chaveDoIp(int $biz, ?string $ip): string
    {
        return 'assoc-cadastro-ip:'.$biz.':'.hash_hmac('sha256', (string) $ip, (string) config('app.key'));
    }

    public static function chaveDaAssociacao(Associacao $a): string
    {
        return 'assoc-cadastro-associacao:'.(int) $a->business_id.':'.(int) $a->id;
    }

    private static function chaveDoLock(int $biz, string $hashDoCelular): string
    {
        return 'assoc-cadastro-lock:'.$biz.':'.$hashDoCelular;
    }

    /** Celular canônico de uma ficha (pedido sem `celular_hash`): a mesma chave do processar(). */
    private function celularCanonicoDoContato(int $biz, int $contato): string
    {
        $mobile = (string) DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->value('mobile');
        $canonico = CelularDoContato::canonico($mobile);

        return $canonico !== '' ? $canonico : 'contato:'.$contato;
    }

    /** Número novo: pedido com nome, cidade e celular cifrados e o link pelo WhatsApp do número (sem contato). */
    private function pedirConfirmacaoDeNumeroNovo(Associacao $a, string $nacional, string $nome, string $cidade): bool
    {
        $hash = self::hashDoCelular($nacional);
        $aberto = DB::table('assoc_cadastros_pendentes')->where('business_id', (int) $a->business_id)->where('celular_hash', $hash)
            ->whereNull('confirmado_em')->where('expires_at', '>', now())->where('created_at', '>=', now()->subMinutes(self::JANELA_MINUTOS))->exists();
        if ($aberto) {
            return false;
        }
        $extra = ['celular_hash' => $hash, 'celular_cifrado' => Crypt::encryptString($nacional), 'nome_cifrado' => Crypt::encryptString($nome),
            'cidade_cifrada' => $cidade !== '' ? Crypt::encryptString($cidade) : null];
        $enviado = false;
        if (app()->bound(EnviaConviteWhatsappSigiloso::class)) {
            DB::beginTransaction();
            try {
                [$token, $pin] = $this->registrarPendente($a, null, $extra);
                $formato = self::TEXTO_CONFIRMAR;
                $r = app(EnviaConviteWhatsappSigiloso::class)->enviarSigiloso((int) $a->business_id, $nacional, (string) Str::of($nome)->before(' '),
                    sprintf($formato, $this->nomeCurto($a), $this->urlConfirmar($token), $pin), sprintf($formato, $this->nomeCurto($a), $this->urlConfirmar($token), self::MASCARA_PIN));
                $enviado = (bool) $r['enviado'];
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }
            $enviado ? DB::commit() : DB::rollBack();
        }
        if (! $enviado) {
            // Sem canal: o pedido fica pendente, sem link na mão de ninguém (a associação cadastra pela tela).
            $this->registrarPendente($a, null, $extra);
        }

        return $enviado;
    }

    private function base(): string
    {
        return rtrim((string) config('associacoes.portal.url_base', url('/')), '/');
    }

    private function recebe(?Associacao $a): bool
    {
        return $a !== null && $a->situacao === 'ativa' && $a->empresa_id === null && $this->acesso->pacoteAtivo((int) $a->business_id);
    }

    /** 1 a cada 10 min e 3 por dia, por empresa + celular canônico (com nono dígito). Incrementa e compara. */
    private function dentroDoLimite(int $biz, string $nacional): bool
    {
        $chave = 'assoc-cadastro:'.$biz.':'.self::hashDoCelular($nacional);
        if (RateLimiter::hit($chave.':janela', self::JANELA_MINUTOS * 60) > 1) {
            return false;
        }

        return RateLimiter::hit($chave.':dia', 86400) <= self::MAX_POR_DIA;
    }

    /** @param  array<string, bool>  $aceites */
    private function criarAssociada(Associacao $a, int $contato, array $aceites): Associada
    {
        // SUPERADMIN: grava na empresa da associação (sem sessão).
        $associada = Associada::withoutGlobalScopes()->create([
            'business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->id, 'contact_id' => $contato,
            'entrou_em' => now()->toDateString(),
            // Com a aprovação ligada, a pessoa confirma o número e espera a diretoria: ainda não é associada.
            'situacao' => app(\App\Services\Funcoes\FuncoesDaEmpresa::class)->ligada((int) $a->business_id, 'associacoes', 'aprovar_cadastro') ? 'aguardando' : 'ativa',
        ]);
        foreach ($this->consentimentos->finalidades() as $f) {
            if (filter_var($aceites[$f] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $this->consentimentos->conceder($associada, $f, self::CANAL);
            }
        }

        return $associada;
    }

    /**
     * Link + PIN do app (ADR 0488 · o link antigo da área saiu em 2026-12-05) só pelo WhatsApp do número da
     * ficha. Se o aviso não sai, a emissão volta atrás. Link vivo emitido há menos de 10 min não é reemitido.
     */
    private function entregarAcesso(Associacao $a, Associada $associada): bool
    {
        if ($associada->situacao !== 'ativa' || ! app()->bound(AvisaClienteWhatsappSigiloso::class)) {
            return false;
        }
        // Link do app vivo da MESMA pessoa (paciente do mesmo contato, na empresa dela), emitido há pouco.
        $paciente = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa e contato da PRÓPRIA associada.
            ->where('business_id', (int) $associada->business_id)->where('contact_id', (int) $associada->contact_id)->value('id');
        $recente = $paciente !== null && PortalToken::withoutGlobalScopes() // SUPERADMIN: links do PRÓPRIO paciente, na empresa dele.
            ->where('business_id', (int) $associada->business_id)->where('patient_id', (int) $paciente)
            ->whereNull('revoked_at')->where('expires_at', '>', now())->where('created_at', '>=', now()->subMinutes(self::JANELA_MINUTOS))->exists();
        if ($recente) {
            return false;
        }

        // A mensagem leva o nome da associação DA associada (não a do link usado).
        // SUPERADMIN: associação da própria associada, na empresa dela.
        $daAssociada = Associacao::withoutGlobalScopes()->where('business_id', (int) $associada->business_id)->whereKey((int) $associada->associacao_id)->first() ?? $a;

        return $this->enviarComPin((int) $associada->business_id, (int) $associada->contact_id, function () use ($daAssociada, $associada): array {
            $link = app(LinkDoAppDaAssociada::class)->emitir($associada);

            return [self::TEXTO_ACESSO, $this->nomeCurto($daAssociada), $link['link'], $link['pin']];
        });
    }

    /** Ficha que existe e não é associada: pedido pendente + link para confirmar pelo WhatsApp DA FICHA. */
    private function pedirConfirmacao(Associacao $a, int $contato, string $nacional): bool
    {
        $aberto = DB::table('assoc_cadastros_pendentes')->where('business_id', (int) $a->business_id)->where('contact_id', $contato)
            ->whereNull('confirmado_em')->where('expires_at', '>', now())->where('created_at', '>=', now()->subMinutes(self::JANELA_MINUTOS))->exists();
        if ($aberto) {
            return false;
        }
        $enviado = app()->bound(AvisaClienteWhatsappSigiloso::class)
            && $this->enviarComPin((int) $a->business_id, $contato, function () use ($a, $contato, $nacional): array {
                [$token, $pin] = $this->registrarPendente($a, $contato, ['celular_hash' => self::hashDoCelular($nacional)]);

                return [self::TEXTO_CONFIRMAR, $this->nomeCurto($a), $this->urlConfirmar($token), $pin];
            });
        if (! $enviado) {
            // Sem canal: o pedido fica pendente, sem link na mão de ninguém; a associação cadastra pela
            // tela de associadas (cadastro pela diretoria, com os aceites) quando a pessoa a procurar.
            $this->registrarPendente($a, $contato, ['celular_hash' => self::hashDoCelular($nacional)]);
        }

        return $enviado;
    }

    /**
     * @param  array<string, string|null>  $extra
     * @return array{0: string, 1: string} token e PIN (só em memória; no banco, os hashes)
     */
    private function registrarPendente(Associacao $a, ?int $contato, array $extra = []): array
    {
        do {
            $token = Str::random(40);
        } while (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1);
        $pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        DB::table('assoc_cadastros_pendentes')->insert([
            'business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->id, 'contact_id' => $contato,
            'token_hash' => hash('sha256', $token), 'pin_hash' => Hash::make($pin), 'tentativas' => 0,
            'expires_at' => now()->addHours(self::VALIDADE_CONFIRMACAO_HORAS), 'created_at' => now(), 'updated_at' => now(),
        ] + $extra);

        return [$token, $pin];
    }

    /**
     * Emite (numa transação) e manda pelo WhatsApp com o PIN só no envio; a conversa grava "PIN ••••".
     * Se o aviso não é aceito, desfaz a emissão.
     *
     * @param  callable(): array{0: string, 1: string, 2: string, 3: string}  $emitir  [formato, associação, link, pin]
     */
    private function enviarComPin(int $biz, int $contato, callable $emitir): bool
    {
        DB::beginTransaction();
        try {
            [$formato, $nome, $link, $pin] = $emitir();
            $r = app(AvisaClienteWhatsappSigiloso::class)->avisarSigiloso($biz, $contato,
                sprintf($formato, $nome, $link, $pin), sprintf($formato, $nome, $link, self::MASCARA_PIN));
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        if (! $r['enviado']) {
            DB::rollBack();

            return false;
        }
        DB::commit();

        return true;
    }

    private function nomeCurto(Associacao $a): string
    {
        return (string) ($a->sigla ?: $a->nome);
    }

    private function criarContato(int $biz, string $nome, string $celular, string $cidade): int
    {
        // Sem usuário logado: o cadastro fica em nome do dono da empresa da associação.
        $dono = (int) DB::table('business')->where('id', $biz)->value('owner_id');
        $criado = $this->contatos->createNewContact(array_filter([
            'business_id' => $biz, 'type' => 'customer', 'is_customer' => 1, 'contact_type' => 'person', 'name' => $nome, 'mobile' => $celular,
            'city' => $cidade !== '' ? $cidade : null, 'contact_status' => 'active', 'created_by' => $dono,
        ], static fn ($v) => $v !== null));

        return (int) $criado['data']->id;
    }
}