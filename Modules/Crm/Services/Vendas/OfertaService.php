<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use App\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Proposta com itens (US-CRM-104 a US-CRM-106): mensalidade e implantação, até três opções, desconto,
 * validade, versões, aprovação e link em que o cliente aceita ou recusa.
 *
 * Valor: cada linha é preço × quantidade − desconto, arredondada a 2 casas; o total é a soma das linhas.
 * O servidor sempre refaz a conta; o que a tela manda como total é ignorado.
 * Enviada não se edita: mudar cria uma versão nova e o link antigo deixa de valer.
 * Do link só o sha256 fica no banco. A empresa vem do token, nunca da URL (ADR 0093).
 * Com a função desligada ou o negócio fechado, o link não responde mais por ele.
 */
final class OfertaService
{
    public const EDITAVEIS = ['rascunho', 'aprovacao', 'liberada'];

    public function __construct(
        private readonly RecursosDeVendas $recursos,
        private readonly AjustesDeVendas $ajustes,
        private readonly RegrasDeVendas $regras,
        private readonly TarefasDoNegocio $tarefas,
    ) {}

    /**
     * Cria a proposta do negócio, corrige o rascunho ou abre a versão nova de uma já enviada.
     *
     * @param  array{titulo: string, texto?: ?string, valida_ate: string, opcoes: list<array<string, mixed>>, comparativo?: ?array<int, array<string, string>>, edicao?: ?int}  $d  `edicao` é a que a tela leu
     */
    public function salvar(int $businessId, int $dealId, ?int $ofertaId, array $d, int $userId): int
    {
        $valida = Carbon::parse($d['valida_ate'])->startOfDay();
        if ($valida->lt(today()) || $valida->gt(today()->addYear())) {
            throw new \DomainException('A validade vai de hoje até um ano.');
        }
        $itens = $this->itens($businessId, $d['opcoes']);
        $opcoes = $this->totais($d['opcoes'], $itens);
        $desconto = max(array_column($opcoes, 'desconto_pct'));

        return DB::transaction(function () use ($businessId, $dealId, $ofertaId, $d, $valida, $itens, $opcoes, $desconto, $userId) {
            $deal = DB::table('crm_deals')->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $dealId)->lockForUpdate()->first();
            abort_if($deal === null, 404);
            if (in_array($deal->stage, ['ganho', 'perdido'], true)) {
                throw new \DomainException('Negócio fechado não recebe proposta. Reabra antes.');
            }
            $antiga = null;
            if ($ofertaId !== null) {
                $antiga = $this->linha($businessId, $ofertaId, $dealId);
                if (in_array($antiga->situacao, ['aceita', 'substituida'], true)) {
                    throw new \DomainException($antiga->situacao === 'aceita' ? 'Proposta aceita não muda. Faça outra para o que falta.' : 'Esta versão já foi substituída.');
                }
                if ((int) ($d['edicao'] ?? -1) !== (int) $antiga->edicao) {
                    throw new \DomainException('Outra pessoa mudou esta proposta enquanto você editava. Atualize a tela e confira antes de salvar.');
                }
            }
            $niveis = $this->niveis($businessId, $desconto);
            $campos = [
                'titulo' => mb_substr(trim($d['titulo']), 0, 191), 'texto' => ($d['texto'] ?? null) ?: null, 'opcoes' => json_encode($opcoes, JSON_UNESCAPED_UNICODE),
                'comparativo' => ! empty($d['comparativo']) ? json_encode(array_values($d['comparativo']), JSON_UNESCAPED_UNICODE) : null, 'desconto_pct' => $desconto,
                'niveis_exigidos' => $niveis, 'situacao' => $niveis > 0 ? 'aprovacao' : 'rascunho', 'valida_ate' => $valida->toDateString(), 'updated_at' => now(),
            ];
            $mudou = $antiga === null ? [] : $this->diferenca($antiga, $campos, $itens);
            $autores = $antiga !== null ? (array) json_decode((string) $antiga->autores, true) : [];
            if ($antiga === null || isset($mudou['Itens']) || isset($mudou['Desconto'])) {
                $autores = array_values(array_unique([...$autores, $userId]));
            }
            $campos['autores'] = json_encode($autores);
            $nova = $antiga === null || ! in_array($antiga->situacao, self::EDITAVEIS, true);
            if ($nova) {
                // Um número por vez na empresa: duas propostas no mesmo instante esperam em vez de travar uma à outra.
                DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
                $numero = $antiga->numero ?? 1 + (int) DB::table('crm_ofertas')->where('business_id', $businessId)->lockForUpdate()->max('numero');
                $versao = $antiga === null ? 1 : 1 + (int) DB::table('crm_ofertas')->where('business_id', $businessId)->where('numero', $numero)->max('versao');
                if ($antiga !== null) {
                    DB::table('crm_ofertas')->where('id', $antiga->id)->update(['situacao' => 'substituida', 'updated_at' => now()]);
                }
                $id = (int) DB::table('crm_ofertas')->insertGetId($campos + ['business_id' => $businessId, 'deal_id' => $dealId, 'contact_id' => $deal->contact_id, 'numero' => $numero, 'versao' => $versao,
                    'anterior_id' => $antiga->id ?? null, 'created_by' => $userId, 'created_at' => now()]);
                HistoriaDoNegocio::anotar($businessId, $dealId, 'proposta', $versao === 1 ? "Proposta {$numero} criada" : "Proposta {$numero}, versão {$versao}: a anterior deixou de valer", ['oferta_id' => $id] + ($mudou === [] ? [] : self::antesEDepois($mudou)), $userId);
            } else {
                $id = (int) $antiga->id;
                DB::table('crm_ofertas')->where('id', $id)->update($campos + ['edicao' => (int) $antiga->edicao + 1]);
                if ($mudou !== []) {
                    HistoriaDoNegocio::anotar($businessId, $dealId, 'proposta', "Proposta {$antiga->numero} corrigida", ['oferta_id' => $id] + self::antesEDepois($mudou), $userId);
                }
                DB::table('crm_oferta_itens')->where('oferta_id', $id)->delete();
                DB::table('crm_oferta_aprovacoes')->where('oferta_id', $id)->delete(); // mudou, aprova de novo
            }
            foreach ($itens as $n => $i) {
                DB::table('crm_oferta_itens')->insert($i + ['business_id' => $businessId, 'oferta_id' => $id, 'ordem' => $n, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $id;
        });
    }

    /**
     * O que muda no rascunho, para a história: rótulo => [antes, depois], já em texto.
     *
     * @param  array<string, mixed>  $campos
     * @param  list<array<string, mixed>>  $itens
     * @return array<string, array{0: string, 1: string}>
     */
    private function diferenca(object $o, array $campos, array $itens): array
    {
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%';
        $rs = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
        $lista = fn (iterable $l): string => collect($l)->map(fn ($i) => (array) $i)->map(fn ($i) => rtrim(rtrim(number_format((float) $i['quantidade'], 3, ',', ''), '0'), ',').' x '.$i['descricao'].' '.$rs($i['preco']).((float) $i['desconto_pct'] > 0 ? ' menos '.$pct($i['desconto_pct']) : '').($i['tipo'] === 'mensal' ? ' por mês' : ''))->implode('; ');
        $total = fn ($json): string => collect((array) json_decode((string) $json, true))->map(fn ($op) => $rs($op['mensal']).' por mês e '.$rs($op['unico']).' uma vez')->implode(' | ');
        $antes = DB::table('crm_oferta_itens')->where('oferta_id', $o->id)->orderBy('opcao')->orderBy('ordem')->get();
        $pares = ['Título' => [(string) $o->titulo, (string) $campos['titulo']], 'Desconto' => [$pct($o->desconto_pct), $pct($campos['desconto_pct'])], 'Total' => [$total($o->opcoes), $total($campos['opcoes'])], 'Itens' => [$lista($antes), $lista($itens)],
            'Validade' => [Carbon::parse($o->valida_ate)->format('d/m/Y'), Carbon::parse($campos['valida_ate'])->format('d/m/Y')], 'Texto' => [(string) $o->texto, (string) $campos['texto']]];

        return array_filter($pares, fn ($p) => $p[0] !== $p[1]);
    }

    /** @param array<string, array{0: string, 1: string}> $mudou */
    private static function antesEDepois(array $mudou): array
    {
        $curto = fn (int $n) => array_map(fn ($p) => mb_substr($p[$n], 0, 400), $mudou);

        return ['antes' => $curto(0), 'depois' => $curto(1)];
    }

    /** Aprova ou recusa o desconto. Quem fez a proposta ou mudou os valores não aprova; cada nível é de uma pessoa diferente. */
    public function aprovar(int $businessId, int $id, bool $sim, ?string $comentario, User $user): void
    {
        DB::transaction(function () use ($businessId, $id, $sim, $comentario, $user) {
            $o = $this->linha($businessId, $id);
            if ($o->situacao !== 'aprovacao') {
                throw new \DomainException('Esta proposta não está esperando aprovação.');
            }
            if (in_array((int) $user->id, [(int) $o->created_by, ...array_map('intval', (array) json_decode((string) $o->autores, true))], true)) {
                throw new \DomainException('Quem fez a proposta ou mudou os valores não aprova o próprio desconto.');
            }
            $feitas = DB::table('crm_oferta_aprovacoes')->where('oferta_id', $id)->pluck('user_id')->map(fn ($i) => (int) $i)->all();
            $nivel = count($feitas) + 1;
            if (in_array((int) $user->id, $feitas, true)) {
                throw new \DomainException('Você já aprovou. O segundo nível é de outra pessoa.');
            }
            abort_unless($user->can('crm.vendas.gerir'), 403);
            if ($nivel === 2 && ! in_array((int) $user->id, array_map('intval', $this->ajustes->ler($businessId, 'desconto')['aprovadores_2']), true)) {
                throw new \DomainException('O segundo nível é de quem está na lista de aprovadores.');
            }
            DB::table('crm_oferta_aprovacoes')->insert(['business_id' => $businessId, 'oferta_id' => $id, 'nivel' => $nivel, 'aprovada' => $sim, 'comentario' => $comentario !== null ? mb_substr($comentario, 0, 500) : null, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $situacao = ! $sim ? 'rascunho' : ($nivel >= (int) $o->niveis_exigidos ? 'liberada' : 'aprovacao');
            DB::table('crm_ofertas')->where('id', $id)->update(['situacao' => $situacao, 'edicao' => (int) $o->edicao + 1, 'updated_at' => now()]);
            HistoriaDoNegocio::anotar($businessId, (int) $o->deal_id, 'aprovacao', ($sim ? 'Desconto aprovado' : 'Desconto recusado')." (nível {$nivel})".($comentario ? ': '.$comentario : ''), ['oferta_id' => $id], (int) $user->id);
            if (! $sim) { // volta para o vendedor corrigir; a próxima versão pede aprovação de novo
                DB::table('crm_oferta_aprovacoes')->where('oferta_id', $id)->delete();
            }
        });
    }

    /**
     * Link novo para o cliente e o texto pronto para o vendedor mandar. Nada é enviado daqui.
     *
     * @return array{url: string, texto: string}
     */
    public function link(int $businessId, int $id, int $userId): array
    {
        return DB::transaction(function () use ($businessId, $id, $userId) {
            $o = $this->linha($businessId, $id);
            if ($o->situacao === 'aprovacao' || ($o->situacao === 'rascunho' && (int) $o->niveis_exigidos > 0)) {
                throw new \DomainException('O desconto passa do limite. A proposta só vai ao cliente depois de aprovada.');
            }
            if (! in_array($o->situacao, ['rascunho', 'liberada', 'enviada'], true)) {
                throw new \DomainException('Esta proposta não vai mais ao cliente.');
            }
            if ($this->negocioFechado($o)) {
                throw new \DomainException('Negócio fechado não manda proposta. Reabra antes.');
            }
            if (Carbon::parse($o->valida_ate)->endOfDay()->isPast()) {
                throw new \DomainException('A validade passou. Mude a data antes de mandar.');
            }
            $token = Str::random(48);
            DB::table('crm_ofertas')->where('id', $id)->update(['token_hash' => self::hash($token), 'situacao' => 'enviada', 'enviada_em' => $o->enviada_em ?? now(), 'edicao' => (int) $o->edicao + 1, 'updated_at' => now()]);
            HistoriaDoNegocio::anotar($businessId, (int) $o->deal_id, 'proposta', "Link da proposta {$o->numero}, versão {$o->versao}, gerado", ['oferta_id' => $id], $userId);
            $url = url('/proposta/'.$token);
            // Quem decide a compra é quem lê; sem ela, o cadastro da pessoa. Nome de empresa não vira “Oi, Gráfica!”.
            $nome = ComoChamar::primeiroNome($businessId, (int) $o->deal_id, $o->contact_id !== null ? (int) $o->contact_id : null);
            $texto = 'Oi'.($nome !== '' ? ', '.$nome : '').'! Segue a proposta “'.$o->titulo.'”, válida até '.Carbon::parse($o->valida_ate)->format('d/m/Y').'. Dá para ver e responder por aqui: '.$url;

            return ['url' => $url, 'texto' => $texto];
        });
    }

    /** O vendedor desiste do que mandou: o link passa a dizer que a proposta foi cancelada. Aceita não se cancela. */
    public function cancelar(int $businessId, int $id, ?string $motivo, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $motivo, $userId) {
            // Mesma ordem de quem edita e de quem aceita: primeiro o negócio, depois a proposta.
            DB::table('crm_deals')->where('business_id', $businessId)->where('id', DB::table('crm_ofertas')->where('business_id', $businessId)->where('id', $id)->value('deal_id'))->lockForUpdate()->value('id');
            $o = $this->linha($businessId, $id);
            if (! in_array($o->situacao, [...self::EDITAVEIS, 'enviada'], true)) {
                throw new \DomainException($o->situacao === 'aceita' ? 'O cliente já aceitou esta proposta.' : 'Esta proposta não vale mais.');
            }
            DB::table('crm_ofertas')->where('id', $id)->update(['situacao' => 'cancelada', 'motivo' => ($motivo = trim((string) $motivo)) !== '' ? mb_substr($motivo, 0, 1000) : null, 'edicao' => (int) $o->edicao + 1, 'updated_at' => now()]);
            HistoriaDoNegocio::anotar($businessId, (int) $o->deal_id, 'proposta', "Proposta {$o->numero} cancelada".($motivo !== '' ? ': '.$motivo : ''), ['oferta_id' => $id], $userId);
        });
    }

    /** @return array<string, mixed>|null o que o cliente vê; nunca custo, limite, comentário de aprovação nem desconto máximo */
    public function paraCliente(string $token): ?array
    {
        $o = $this->peloToken($token);

        return $o === null ? null : $this->documento($o) + ['situacao' => $this->situacaoParaCliente($o), 'opcao_aceita' => $o->opcao_aceita !== null ? (int) $o->opcao_aceita : null,
            'decidida_por' => $o->decidida_por, 'decidida_em' => $o->decidida_em ? Carbon::parse($o->decidida_em)->format('d/m/Y H:i') : null];
    }

    /** Robô que monta a prévia do link (WhatsApp, redes, busca) não é o cliente. Celular da marca Cubot é. */
    public static function ehPrevia(?string $navegador): bool
    {
        return trim((string) $navegador) === '' || preg_match('#^WhatsApp/|facebookexternalhit|facebookcatalog|(?<!cu)bot\b|crawler|spider|preview|^(curl|wget|python|okhttp|axios|go-http|java)/#i', (string) $navegador) === 1;
    }

    /** O cliente abriu. Quem é da empresa que vende não conta, nem a prévia que o aplicativo de mensagem monta sozinho. */
    public function abriu(string $token, ?User $user, ?string $navegador): void
    {
        $o = $this->peloToken($token);
        if (self::ehPrevia($navegador) || $o === null || ($user !== null && (int) $user->business_id === (int) $o->business_id)) {
            return;
        }
        DB::table('crm_ofertas')->where('id', $o->id)->update(['aberta_em' => $o->aberta_em ?? now(), 'ultima_abertura_em' => now(), 'aberturas' => DB::raw('aberturas + 1')]);
        if ($o->aberta_em === null) {
            HistoriaDoNegocio::anotar((int) $o->business_id, (int) $o->deal_id, 'proposta', 'O cliente abriu a proposta', ['oferta_id' => (int) $o->id]);
            $this->regras->aconteceu((int) $o->business_id, (int) $o->deal_id, $this->dono($o), 'proposta_aberta');
        }
    }

    /**
     * Aceite ou recusa do cliente. O segundo clique não grava outro.
     *
     * @param  array{opcao?: ?int, nome?: ?string, cargo?: ?string, motivo?: ?string, total_visto?: string|float|null}  $r
     */
    public function decidir(string $token, bool $aceita, array $r, ?string $ip, ?string $navegador): string
    {
        return DB::transaction(function () use ($token, $aceita, $r, $ip, $navegador) {
            $o = $this->peloToken($token);
            abort_if($o === null, 404);
            // Mesma ordem de quem edita: primeiro o negócio, depois a proposta.
            DB::table('crm_deals')->where('id', $o->deal_id)->lockForUpdate()->value('id');
            $o = $this->linha((int) $o->business_id, (int) $o->id);
            if ($o->situacao === 'aceita') {
                return 'Esta proposta já foi aceita.';
            }
            $s = $this->situacaoParaCliente($o);
            if ($s !== 'aberta') {
                throw new \DomainException(self::AVISO[$s]);
            }

            return $this->gravarDecisao($o, $aceita, $r, $ip, $navegador);
        });
    }

    public const COMO = ['telefone' => 'por telefone', 'whatsapp' => 'pelo WhatsApp', 'email' => 'por e-mail', 'pessoalmente' => 'pessoalmente', 'papel' => 'em papel assinado'];

    /**
     * O cliente disse sim fora do link: por telefone, WhatsApp, e-mail ou papel. Vale como aceite, com o mesmo
     * retrato, e em todo lugar aparece quem registrou e por onde o cliente respondeu.
     */
    public function registrarAceite(int $businessId, int $id, int $opcao, string $nome, string $como, User $quem): void
    {
        if (! isset(self::COMO[$como])) {
            throw new \DomainException('Diga por onde o cliente aceitou.');
        }
        if (mb_strlen(trim($nome)) < 3) {
            throw new \DomainException('Escreva o nome de quem aceitou.');
        }
        DB::transaction(function () use ($businessId, $id, $opcao, $nome, $como, $quem) {
            // Mesma ordem de quem edita e de quem aceita: primeiro o negócio, depois a proposta.
            DB::table('crm_deals')->where('business_id', $businessId)->where('id', DB::table('crm_ofertas')->where('business_id', $businessId)->where('id', $id)->value('deal_id'))->lockForUpdate()->value('id');
            $o = $this->linha($businessId, $id);
            if ($o->situacao === 'aceita') {
                return; // segundo clique, ou o cliente aceitou pelo link enquanto a tela estava aberta
            }
            if ($o->situacao === 'aprovacao' || ($o->situacao === 'rascunho' && (int) $o->niveis_exigidos > 0)) {
                throw new \DomainException('O desconto passa do limite. O aceite só vale depois de aprovado.');
            }
            if (! in_array($o->situacao, ['rascunho', 'liberada', 'enviada'], true)) {
                throw new \DomainException('Esta proposta não vale mais.');
            }
            if ($this->negocioFechado($o)) {
                throw new \DomainException('Negócio fechado não recebe aceite. Reabra antes.');
            }
            if (Carbon::parse($o->valida_ate)->endOfDay()->isPast()) {
                throw new \DomainException('A validade passou. Mude a data antes de registrar o aceite.');
            }
            $assina = mb_substr(trim($nome), 0, 60).' ('.self::COMO[$como].', registrado por '.mb_substr(trim((string) $quem->first_name) ?: 'alguém da equipe', 0, 25).')';
            $this->gravarDecisao($o, true, ['opcao' => $opcao, 'nome' => $assina], null, null, (int) $quem->id);
        });
    }

    /** Retrato, valor do negócio, história e tarefa: igual para o clique do cliente e para o aceite registrado pela equipe. */
    private function gravarDecisao(object $o, bool $aceita, array $r, ?string $ip, ?string $navegador, ?int $userId = null): string
    {
        $doc = $this->documento($o);
        $nome = trim((string) ($r['nome'] ?? ''));
        $campos = ['decidida_em' => now(), 'decidida_ip' => $ip, 'decidida_navegador' => $navegador !== null ? mb_substr($navegador, 0, 255) : null, 'decidida_por' => $nome !== '' ? mb_substr($nome, 0, 120) : null, 'updated_at' => now()];
        if ($aceita) {
            $opcao = (int) ($r['opcao'] ?? 1);
            $escolhida = collect($doc['opcoes'])->firstWhere('opcao', $opcao);
            if ($escolhida === null || mb_strlen($nome) < 3) {
                throw new \DomainException($escolhida === null ? 'Escolha uma das opções.' : 'Escreva o seu nome para aceitar.');
            }
            $retrato = json_encode(['proposta' => $doc, 'opcao' => $opcao], JSON_UNESCAPED_UNICODE);
            $campos += ['situacao' => 'aceita', 'enviada_em' => $o->enviada_em ?? now(), 'opcao_aceita' => $opcao, 'decidida_cargo' => ($r['cargo'] ?? null) ? mb_substr((string) $r['cargo'], 0, 80) : null, 'retrato' => $retrato, 'retrato_hash' => hash('sha256', $retrato)];
        } else {
            $motivo = trim((string) ($r['motivo'] ?? ''));
            if (mb_strlen($motivo) < 3) {
                throw new \DomainException('Conte por que a proposta não serve.');
            }
            $retrato = json_encode(['proposta' => $doc], JSON_UNESCAPED_UNICODE);
            $campos += ['situacao' => 'recusada', 'motivo' => mb_substr($motivo, 0, 1000), 'retrato' => $retrato, 'retrato_hash' => hash('sha256', $retrato)];
        }
        DB::table('crm_ofertas')->where('id', $o->id)->update($campos);
        if ($aceita && ($tudo = PropostasAceitas::do((int) $o->business_id, (int) $o->deal_id)) !== null) {
            DB::table('crm_deals')->where('id', $o->deal_id)->update(['valor_estimado' => round($tudo['mensal'] + $tudo['unico'], 2), 'valor_confirmado' => true, 'versao' => DB::raw('versao + 1'), 'updated_at' => now()]);
        }
        HistoriaDoNegocio::anotar((int) $o->business_id, (int) $o->deal_id, 'proposta', $aceita ? "Proposta {$o->numero} aceita por {$nome}" : 'Proposta recusada: '.trim((string) $r['motivo']), ['oferta_id' => (int) $o->id], $userId);
        // O responsável sempre fica sabendo, com ou sem regra automática: a resposta vira a primeira tarefa dele.
        $this->tarefas->pelaRegra((int) $o->business_id, (int) $o->deal_id, "resposta_{$o->id}", 'retorno', $aceita ? "Proposta {$o->numero} aceita por {$nome}: combinar o começo" : "Proposta {$o->numero} recusada: falar com o cliente", now()->addHours(4)->min(now()->endOfDay()), $this->dono($o));
        $this->regras->aconteceu((int) $o->business_id, (int) $o->deal_id, $this->dono($o), $aceita ? 'proposta_aceita' : 'proposta_recusada');

        return $aceita ? 'Proposta aceita. Obrigado! A equipe já foi avisada.' : 'Resposta enviada. Obrigado por contar o motivo.';
    }

    public const AVISO = ['vencida' => 'A validade desta proposta passou. Peça uma nova.', 'substituida' => 'Há uma versão mais nova desta proposta. Peça o link novo.',
        'recusada' => 'Esta proposta já foi recusada.', 'aceita' => 'Esta proposta já foi aceita.', 'cancelada' => 'Esta proposta foi cancelada. Peça uma nova.', 'encerrada' => 'Esta negociação já foi encerrada. Fale com quem mandou a proposta.', 'indisponivel' => 'Esta proposta não está mais disponível.'];

    /** @return array<string, mixed>|null */
    public function documentoDa(int $businessId, int $id): ?array
    {
        $o = DB::table('crm_ofertas')->where('business_id', $businessId)->where('id', $id)->first();

        return $o === null ? null : $this->documento($o);
    }

    /**
     * Propostas do negócio para a equipe, com aberturas e aprovação.
     *
     * @return list<array<string, mixed>>
     */
    public function doNegocio(int $businessId, int $dealId): array
    {
        return DB::table('crm_ofertas as o')->join('crm_deals as d', 'd.id', '=', 'o.deal_id')->leftJoin('users as u', 'u.id', '=', 'o.created_by')->where('o.business_id', $businessId)->where('o.deal_id', $dealId)
            ->orderByDesc('o.numero')->orderByDesc('o.versao')->get(['o.*', 'u.first_name', 'd.stage as etapa'])
            ->map(fn ($o) => ['id' => (int) $o->id, 'numero' => (int) $o->numero, 'versao' => (int) $o->versao, 'titulo' => (string) $o->titulo, 'situacao' => $this->situacaoParaEquipe($o),
                'opcoes' => array_map(fn ($op) => ['opcao' => (int) $op['opcao'], 'nome' => (string) $op['nome'], 'mensal' => (float) $op['mensal'], 'unico' => (float) $op['unico'], 'desconto' => (float) $op['desconto']], (array) json_decode($o->opcoes, true)), 'desconto_pct' => (float) $o->desconto_pct, 'niveis_exigidos' => (int) $o->niveis_exigidos, 'valida_ate' => Carbon::parse($o->valida_ate)->format('d/m/Y'),
                'aberturas' => (int) $o->aberturas, 'aberta_em' => $o->aberta_em ? Carbon::parse($o->aberta_em)->format('d/m/Y H:i') : null, 'ultima_abertura_em' => $o->ultima_abertura_em ? Carbon::parse($o->ultima_abertura_em)->format('d/m/Y H:i') : null,
                'decidida_por' => $o->decidida_por, 'decidida_em' => $o->decidida_em ? Carbon::parse($o->decidida_em)->format('d/m/Y H:i') : null, 'opcao_aceita' => $o->opcao_aceita !== null ? (int) $o->opcao_aceita : null, 'motivo' => $o->motivo, 'autor' => $o->first_name, 'autor_id' => (int) $o->created_by, 'edicao' => (int) $o->edicao])->all();
    }

    /** @return array<string, mixed>|null rascunho para o formulário */
    public function paraEditar(int $businessId, int $dealId, int $id): ?array
    {
        $o = DB::table('crm_ofertas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('id', $id)->first();
        if ($o === null) {
            return null;
        }
        $nomes = array_column((array) json_decode($o->opcoes, true), 'nome', 'opcao');
        $itens = DB::table('crm_oferta_itens')->where('business_id', $businessId)->where('oferta_id', $id)->orderBy('opcao')->orderBy('ordem')->get()->groupBy('opcao');

        return ['id' => (int) $o->id, 'numero' => (int) $o->numero, 'versao' => (int) $o->versao, 'situacao' => (string) $o->situacao, 'edicao' => (int) $o->edicao, 'titulo' => (string) $o->titulo, 'texto' => $o->texto, 'valida_ate' => (string) $o->valida_ate,
            'comparativo' => json_decode((string) $o->comparativo, true) ?: [],
            'opcoes' => $itens->map(fn ($l, $n) => ['nome' => $nomes[$n] ?? "Opção {$n}", 'itens' => $l->map(fn ($i) => ['tabela_id' => $i->tabela_id !== null ? (int) $i->tabela_id : null, 'descricao' => $i->descricao, 'tipo' => $i->tipo, 'loja' => $i->loja,
                'quantidade' => (float) $i->quantidade, 'preco' => (float) $i->preco, 'desconto_pct' => (float) $i->desconto_pct, 'horas' => $i->horas !== null ? (int) $i->horas : null])->values()->all()])->values()->all()];
    }

    /** @return list<array<string, mixed>> enviadas que vencem em até $dias, e as que o cliente nunca abriu */
    public function paraRetorno(int $businessId, ?array $donos, int $dias = 3): array
    {
        return DB::table('crm_ofertas as o')->join('crm_deals as d', 'd.id', '=', 'o.deal_id')->where('o.business_id', $businessId)->where('d.business_id', $businessId)->whereNull('d.deleted_at')
            ->where('o.situacao', 'enviada')->whereNotIn('d.stage', ['ganho', 'perdido'])->whereDate('o.valida_ate', '>=', today())->when($donos !== null, fn ($q) => $q->whereIn('d.owner_user_id', $donos ?: [0]))
            ->where(fn ($q) => $q->whereDate('o.valida_ate', '<=', today()->addDays($dias))->orWhere(fn ($w) => $w->whereNull('o.aberta_em')->where('o.enviada_em', '<=', now()->subDays(2))))
            ->orderBy('o.valida_ate')->limit(100)->get(['o.id', 'o.deal_id', 'o.numero', 'o.titulo', 'o.valida_ate', 'o.aberta_em'])
            ->map(fn ($o) => ['id' => (int) $o->id, 'negocio_id' => (int) $o->deal_id, 'titulo' => $o->titulo, 'valida_ate' => Carbon::parse($o->valida_ate)->format('d/m/Y'),
                'motivo' => $o->aberta_em === null ? 'O cliente ainda não abriu' : 'Vence '.(Carbon::parse($o->valida_ate)->isToday() ? 'hoje' : 'em '.(int) today()->diffInDays(Carbon::parse($o->valida_ate)).' dia(s)')])->all();
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array<string, mixed> */
    private function documento(object $o): array
    {
        $empresa = DB::table('business')->where('id', $o->business_id)->value('name');
        $cliente = DB::table('contacts')->where('business_id', $o->business_id)->where('id', $o->contact_id)->first(['name', 'supplier_business_name']);
        $itens = DB::table('crm_oferta_itens')->where('business_id', $o->business_id)->where('oferta_id', $o->id)->orderBy('opcao')->orderBy('ordem')->get();

        return [
            'empresa' => (string) $empresa, 'cliente' => trim((string) (($cliente->supplier_business_name ?? '') ?: ($cliente->name ?? ''))), 'numero' => (int) $o->numero, 'versao' => (int) $o->versao, 'titulo' => (string) $o->titulo,
            'texto' => $o->texto, 'valida_ate' => Carbon::parse($o->valida_ate)->format('d/m/Y'), 'comparativo' => json_decode((string) $o->comparativo, true) ?: [],
            'opcoes' => array_map(fn ($op) => ['opcao' => (int) $op['opcao'], 'nome' => (string) $op['nome'], 'mensal' => (float) $op['mensal'], 'unico' => (float) $op['unico'], 'desconto' => (float) $op['desconto'], 'valor_do_negocio' => (float) $op['valor_do_negocio'],
                'itens' => $itens->where('opcao', $op['opcao'])->map(fn ($i) => ['descricao' => (string) $i->descricao, 'tipo' => (string) $i->tipo, 'loja' => $i->loja, 'quantidade' => (float) $i->quantidade, 'preco' => (float) $i->preco, 'desconto_pct' => (float) $i->desconto_pct, 'total' => (float) $i->total, 'horas' => $i->horas !== null ? (int) $i->horas : null])->values()->all()], (array) json_decode($o->opcoes, true)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function itens(int $businessId, array $opcoes): array
    {
        if ($opcoes === [] || count($opcoes) > 3) {
            throw new \DomainException('A proposta tem de uma a três opções.');
        }
        $soTabela = $this->recursos->ligado($businessId, 'tabela_de_precos');
        $tabela = DB::table('crm_tabela_precos')->where('business_id', $businessId)->where('ativo', true)->get()->keyBy('id');
        $saida = [];
        foreach (array_values($opcoes) as $n => $op) {
            if (empty($op['itens'])) {
                throw new \DomainException('Toda opção precisa de ao menos um item.');
            }
            foreach ($op['itens'] as $i) {
                $t = ! empty($i['tabela_id']) ? $tabela->get((int) $i['tabela_id']) : null;
                if (! empty($i['tabela_id']) && $t === null) {
                    throw new \DomainException('Um item não está mais na tabela de preços.');
                }
                if ($soTabela && $t === null) {
                    throw new \DomainException('Escolha os itens da tabela de preços.');
                }
                $tipo = $t->tipo ?? (string) ($i['tipo'] ?? '');
                // O nome também é o da tabela: item barato não vai ao cliente com o nome do caro.
                $descricao = trim((string) ($t->nome ?? $i['descricao'] ?? ''));
                $q = BigDecimal::of((string) ($i['quantidade'] ?? 1))->toScale(3, RoundingMode::HALF_UP);
                // Item da tabela sai pelo preço dela: a diferença aparece como desconto, nunca escondida no preço.
                $preco = BigDecimal::of((string) ($t->preco ?? $i['preco'] ?? 0))->toScale(2, RoundingMode::HALF_UP);
                $desc = BigDecimal::of((string) ($i['desconto_pct'] ?? 0))->toScale(4, RoundingMode::HALF_UP);
                if (! in_array($tipo, ['mensal', 'unico'], true) || $descricao === '' || $q->isNegativeOrZero() || $preco->isNegative() || $desc->isNegative() || $desc->isGreaterThan(100)) {
                    throw new \DomainException('Confira os itens: descrição, quantidade, preço e desconto.');
                }
                if ($soTabela && ! $q->isEqualTo($q->toScale(0, RoundingMode::DOWN))) {
                    throw new \DomainException('Com a tabela de preços, a quantidade é um número inteiro. Para cobrar menos, use o desconto.');
                }
                $total = $preco->multipliedBy($q)->multipliedBy(BigDecimal::of(100)->minus($desc))->dividedBy(100, 2, RoundingMode::HALF_UP);
                $saida[] = ['opcao' => $n + 1, 'tabela_id' => $t->id ?? null, 'descricao' => mb_substr($descricao, 0, 191), 'tipo' => $tipo, 'loja' => trim((string) ($i['loja'] ?? '')) ?: null, 'quantidade' => (string) $q, 'preco' => (string) $preco,
                    'desconto_pct' => (string) $desc, 'total' => (string) $total, 'horas' => isset($t->horas) ? (int) $t->horas : (isset($i['horas']) && $i['horas'] !== '' ? max(0, (int) $i['horas']) : null)];
            }
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function totais(array $opcoes, array $itens): array
    {
        return array_map(function ($op, int $n) use ($itens) {
            $s = ['mensal' => BigDecimal::zero(), 'unico' => BigDecimal::zero()];
            $cheio = BigDecimal::zero();
            foreach ($itens as $i) {
                if ($i['opcao'] === $n + 1) {
                    $s[$i['tipo']] = $s[$i['tipo']]->plus($i['total']);
                    $cheio = $cheio->plus(BigDecimal::of($i['preco'])->multipliedBy($i['quantidade'])->toScale(2, RoundingMode::HALF_UP));
                }
            }
            $liquido = $s['mensal']->plus($s['unico']);
            $desconto = $cheio->minus($liquido);

            // O desconto que conta para aprovação é o maior entre o da opção inteira e o de uma linha: somar um item caro não esconde o desconto dado em outro.
            $maiorLinha = max(array_map(fn ($i) => $i['opcao'] === $n + 1 ? (float) $i['desconto_pct'] : 0.0, $itens));

            return ['opcao' => $n + 1, 'nome' => mb_substr(trim((string) ($op['nome'] ?? '')) ?: 'Opção '.($n + 1), 0, 80), 'mensal' => (string) $s['mensal']->toScale(2), 'unico' => (string) $s['unico']->toScale(2), 'desconto' => (string) $desconto->toScale(2),
                // Valor do negócio: o que o cliente assina, uma mensalidade mais a implantação.
                'valor_do_negocio' => (string) $liquido->toScale(2), 'desconto_pct' => $maiorLinha];
        }, array_values($opcoes), array_keys(array_values($opcoes)));
    }

    private function niveis(int $businessId, float $desconto): int
    {
        if (! $this->recursos->ligado($businessId, 'aprovar_desconto')) {
            return 0;
        }
        $a = $this->ajustes->ler($businessId, 'desconto');

        return $desconto <= (float) $a['limite'] ? 0 : ($desconto > (float) $a['limite_2'] && $a['aprovadores_2'] !== [] ? 2 : 1);
    }

    private function situacaoParaCliente(object $o): string
    {
        return match (true) {
            in_array($o->situacao, ['aceita', 'recusada', 'substituida', 'cancelada'], true) => $o->situacao,
            $o->situacao !== 'enviada' => 'indisponivel',
            $this->negocioFechado($o) => 'encerrada',
            Carbon::parse($o->valida_ate)->endOfDay()->isPast() => 'vencida',
            default => 'aberta',
        };
    }

    private function situacaoParaEquipe(object $o): string
    {
        return match (true) {
            in_array($o->situacao, [...self::EDITAVEIS, 'enviada'], true) && in_array($o->etapa, ['ganho', 'perdido'], true) => 'encerrada',
            $o->situacao === 'enviada' && Carbon::parse($o->valida_ate)->endOfDay()->isPast() => 'vencida',
            default => (string) $o->situacao,
        };
    }

    /** Ganho ou perdido, o que ficou em aberto não vale mais; reaberto o negócio, volta a valer. */
    private function negocioFechado(object $o): bool
    {
        return DB::table('crm_deals')->where('id', $o->deal_id)->where('business_id', $o->business_id)->where(fn ($q) => $q->whereIn('stage', ['ganho', 'perdido'])->orWhereNotNull('deleted_at'))->exists();
    }

    private function peloToken(string $token): ?object
    {
        $o = DB::table('crm_ofertas')->where('token_hash', self::hash($token))->first();

        return $o !== null && $this->recursos->ligado((int) $o->business_id, 'proposta_com_itens') ? $o : null;
    }

    private function dono(object $o): int
    {
        return (int) DB::table('crm_deals')->where('id', $o->deal_id)->where('business_id', $o->business_id)->value('owner_user_id');
    }

    private function linha(int $businessId, int $id, ?int $dealId = null): object
    {
        $o = DB::table('crm_ofertas')->where('business_id', $businessId)->where('id', $id)->when($dealId !== null, fn ($q) => $q->where('deal_id', $dealId))->lockForUpdate()->first();
        abort_if($o === null, 404);

        return $o;
    }
}
