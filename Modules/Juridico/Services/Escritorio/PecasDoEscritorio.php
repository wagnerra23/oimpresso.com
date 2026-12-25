<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Plataforma\IaSemResposta;
use App\Support\Privacy\TextoSemPessoas;
use App\User;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Ai\Agents\RascunhoDaPecaAgent;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\RegistroDeAcesso;

/** Peça com versões: nenhuma se perde. Rascunho da IA e peça sem aprovação não são protocolados. */
final class PecasDoEscritorio
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly RegistroDeAcesso $registro, private readonly TextoSemPessoas $limpeza, private readonly EquipeDoEscritorio $equipe) {}

    public function criar(Caso $c, string $titulo, string $texto, Authenticatable $quem): int
    {
        if (trim($titulo) === '') {
            throw new DomainException('Dê um nome para a peça.');
        }

        return DB::transaction(function () use ($c, $titulo, $texto, $quem) {
            $id = (int) DB::table('jr_pecas')->insertGetId(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'titulo' => mb_substr(trim($titulo), 0, 191), 'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now(), 'updated_at' => now()]);
            $this->versao($c, $id, $texto, $quem);

            return $id;
        });
    }

    /** @param  list<string>  $fontes  @return int número da versão */
    public function versao(Caso $c, int $pecaId, string $texto, Authenticatable $quem, string $origem = 'pessoa', array $fontes = [], ?string $obs = null): int
    {
        if (mb_strlen(trim($texto)) < 10) {
            throw new DomainException('Escreva o texto da peça.');
        }

        return DB::transaction(function () use ($c, $pecaId, $texto, $quem, $origem, $fontes, $obs) {
            $p = $this->peca($c, $pecaId);
            if ($p->protocolada_em !== null) {
                throw new DomainException('Esta peça já foi protocolada. Crie outra.');
            }
            $ultima = DB::table('jr_peca_versoes')->where('peca_id', $pecaId)->orderByDesc('versao')->first();
            if ($ultima !== null && $origem === 'pessoa' && Crypt::decryptString($ultima->texto) === $texto) {
                return (int) $ultima->versao;
            }
            $n = 1 + (int) ($ultima->versao ?? 0);
            DB::table('jr_peca_versoes')->insert(['business_id' => (int) $c->business_id, 'peca_id' => $pecaId, 'versao' => $n, 'texto' => Crypt::encryptString($texto), 'origem' => $origem, 'fontes' => $fontes !== [] ? json_encode($fontes, JSON_UNESCAPED_UNICODE) : null, 'observacao' => $obs !== null ? mb_substr($obs, 0, 500) : null,
                'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registro->doCaso($c, $quem, 'peca_versao', ['peca_id' => $pecaId, 'versao' => $n]);

            return $n;
        });
    }

    public function texto(Caso $c, int $pecaId, ?int $versao = null): string
    {
        $this->peca($c, $pecaId, false);
        $t = DB::table('jr_peca_versoes')->where('peca_id', $pecaId)->when($versao, fn ($q) => $q->where('versao', $versao))->orderByDesc('versao')->value('texto') ?? throw new DomainException('Versão não encontrada.');

        return Crypt::decryptString($t);
    }

    public function pedirAprovacao(Caso $c, int $pecaId, Authenticatable $quem): void
    {
        DB::transaction(function () use ($c, $pecaId, $quem) {
            $this->peca($c, $pecaId);
            $v = $this->ultima($pecaId);
            if ($v->situacao === 'aprovada') {
                throw new DomainException('A última versão já está aprovada.');
            }
            DB::table('jr_peca_versoes')->where('id', $v->id)->update(['situacao' => 'pedida', 'updated_at' => now()]);
            $this->registro->doCaso($c, $quem, 'peca_para_aprovar', ['peca_id' => $pecaId, 'versao' => (int) $v->versao]);
        });
    }

    /** Aprova ou devolve a última versão. Com a aprovação ligada, quem escreveu não aprova a própria peça. */
    public function decidir(Caso $c, int $pecaId, bool $aprova, ?string $obs, Authenticatable $quem): void
    {
        $this->equipe->recusarEstagiario($quem, (int) $c->id);
        DB::transaction(function () use ($c, $pecaId, $aprova, $obs, $quem) {
            $this->peca($c, $pecaId);
            $v = $this->ultima($pecaId);
            if ($aprova && $v->origem !== 'ia' && (int) $v->created_by === (int) $quem->getAuthIdentifier() && $this->funcoes->ligada((int) $c->business_id, 'juridico', 'aprovacao_peca')) {
                throw new DomainException('Quem escreveu não aprova. Peça a outra pessoa.');
            }
            if (! $aprova && trim((string) $obs) === '') {
                throw new DomainException('Escreva o que precisa mudar.');
            }
            if ($aprova && str_contains(Crypt::decryptString($v->texto), '[completar')) {
                throw new DomainException('Ainda há trechos marcados para completar.');
            }
            DB::table('jr_peca_versoes')->where('id', $v->id)->update(['situacao' => $aprova ? 'aprovada' : 'devolvida', 'observacao' => $aprova ? $v->observacao : mb_substr((string) $obs, 0, 500), 'decidida_por' => (int) $quem->getAuthIdentifier(), 'decidida_em' => now(), 'updated_at' => now()]);
            $this->registro->doCaso($c, $quem, $aprova ? 'peca_aprovada' : 'peca_devolvida', ['peca_id' => $pecaId, 'versao' => (int) $v->versao]);
        });
    }

    public function protocolar(Caso $c, int $pecaId, string $protocolo, Authenticatable $quem): void
    {
        $this->equipe->recusarEstagiario($quem, (int) $c->id);
        DB::transaction(function () use ($c, $pecaId, $protocolo, $quem) {
            $p = $this->peca($c, $pecaId);
            $v = $this->ultima($pecaId);
            if ($p->protocolada_em !== null || trim($protocolo) === '') {
                throw new DomainException($p->protocolada_em !== null ? 'Esta peça já foi protocolada.' : 'Informe o número do protocolo.');
            }
            if ($v->situacao !== 'aprovada' && ($v->origem === 'ia' || $this->funcoes->ligada((int) $c->business_id, 'juridico', 'aprovacao_peca'))) {
                throw new DomainException($v->origem === 'ia' ? 'O texto da inteligência artificial precisa ser aceito por um advogado antes.' : 'A última versão ainda não foi aprovada.');
            }
            DB::table('jr_pecas')->where('id', $pecaId)->update(['protocolada_em' => now(), 'protocolo' => mb_substr(trim($protocolo), 0, 80), 'versao_protocolada' => $v->versao, 'updated_at' => now()]);
            $this->registro->doCaso($c, $quem, 'peca_protocolada', ['peca_id' => $pecaId, 'versao' => (int) $v->versao]);
        });
    }

    /** O que a IA pode usar: andamentos, provas conferidas e o que o advogado colou. @return array<string, string> F1 → texto */
    public function fontes(Caso $c, string $colado = ''): array
    {
        $l = [];
        foreach (DB::table('jr_andamentos')->where('caso_id', $c->id)->orderBy('quando')->limit(40)->get(['quando', 'texto']) as $a) {
            $l[] = 'Andamento de '.date('d/m/Y', strtotime((string) $a->quando)).': '.mb_strimwidth((string) $a->texto, 0, 1500, '…');
        }
        foreach (Prova::query()->where('caso_id', $c->id)->where('leitura', 'conferida')->orderBy('data_documento')->limit(30)->get() as $p) {
            $l[] = 'Prova "'.$p->titulo.'"'.($p->data_documento !== null ? ' de '.$p->data_documento->format('d/m/Y') : '').': '.mb_strimwidth((string) $p->texto_lido, 0, 3000, '…');
        }
        trim($colado) !== '' && $l[] = 'Informado pelo advogado: '.trim($colado);

        return $l === [] ? [] : array_combine(array_map(fn ($i) => 'F'.($i + 1), array_keys($l)), $l);
    }

    /** Grava o rascunho como versão da peça, com as fontes. @return int número da versão */
    public function rascunhar(Caso $c, int $pecaId, string $pedido, string $colado, User $quem): int
    {
        $biz = (int) $c->business_id;
        $this->funcoes->exigir($biz, 'juridico', 'ia_peca');
        $titulo = (string) $this->peca($c, $pecaId, false)->titulo;
        $f = $this->fontes($c, $colado);
        if ($f === []) {
            throw new DomainException('Não há fonte neste caso. Cole os fatos ou confira uma prova antes.');
        }
        $ag = new RascunhoDaPecaAgent;
        if (! in_array($ag->provider() ?? (string) config('ai.default'), (array) config('juridico.ocr.provedores_sem_treino', []), true)) {
            throw new DomainException('A IA configurada não está na lista das que não usam o conteúdo para treino.');
        }
        // Nome das partes sai antes e volta depois: a IA trabalha com [cliente] e [parte contrária].
        $cli = DB::table('contacts')->where('business_id', $biz)->where('id', $c->contact_id)->first(['name', 'mobile', 'landline', 'alternate_number', 'email', 'cpf_cnpj', 'tax_number']);
        $trocas = $this->marcasDasPartes($c, trim((string) $cli?->name));
        $corpo = "Peça: {$titulo}\nO que o advogado quer: ".trim($pedido)."\n<fontes>\n".implode("\n", array_map(fn ($k, $v) => "[{$k}] {$v}", array_keys($f), $f))."\n</fontes>";
        $limpo = $this->limpeza->limpar($corpo, $trocas + $this->limpeza->doCadastro($biz, $corpo),
            $cli !== null ? [$cli->mobile, $cli->landline, $cli->alternate_number, $cli->cpf_cnpj, $cli->tax_number] : [], [$cli?->email]);
        $r = app(LimiteDeIa::class)->usar($biz, 'juridico.ia_peca', fn () => IaSemResposta::avisar(fn () => $ag->prompt($limpo)), (int) $quem->id);
        $texto = trim((string) ($r['texto'] ?? ''));
        preg_match_all('/\[(F\d+)\]/', $texto, $m);
        $usadas = array_values(array_unique($m[1]));
        if ($texto === '' || $usadas === [] || array_diff($usadas, array_keys($f)) !== []) {
            throw new DomainException('O rascunho veio sem fonte conferível e foi descartado. Tente de novo.');
        }
        // Lei, súmula ou julgado que não estava em nenhuma fonte: avisa, para ninguém protocolar citação inventada.
        preg_match_all('/(?:Lei|Decreto|Súmula|REsp|AREsp|RE|ADI|Tema|Provimento|Resolução)\s*(?:n[ºo.]*\s*)?[\d.\/-]{2,}|art(?:igo|\.)\s*\d+/iu', $texto, $cit);
        $novas = array_values(array_unique(array_filter($cit[0], fn ($x) => ! str_contains(mb_strtolower(implode(' ', $f).' '.$pedido), mb_strtolower($x)))));
        foreach ($trocas as $nome => $marca) {
            $texto = str_replace($marca, $nome, $texto);
        }
        // O que saiu e não tem como voltar sozinho o advogado escreve: a peça não é aprovada com "[completar".
        $texto = (string) preg_replace('/\[(pessoa|documento|número|endereço|nascimento|conta|processo|e-mail)\]/u', '[completar: $1]', (string) preg_replace('/\[REDACTED:[A-Z]+\]/', '[completar: dado]', $texto));

        return $this->versao($c, $pecaId, $texto, $quem, 'ia', array_map(fn ($k) => $k.': '.mb_strimwidth($f[$k], 0, 160, '…'), $usadas), $novas !== [] ? 'Citação fora das fontes, confira ou apague: '.implode('; ', $novas) : null);
    }

    /**
     * Marca de cada parte, uma para cada nome, para o nome certo voltar depois.
     *
     * @return array<string, string> nome → marca
     */
    private function marcasDasPartes(Caso $c, string $cliente): array
    {
        $trocas = $cliente !== '' ? [$cliente => '[cliente]'] : [];
        $n = $cliente !== '' ? ['cliente' => 1] : [];
        foreach (DB::table('jr_partes')->where('caso_id', $c->id)->orderBy('id')->get(['nome', 'lado']) as $p) {
            $nome = trim((string) $p->nome);
            if ($nome === '' || isset($trocas[$nome])) {
                continue;
            }
            $lado = ['cliente' => 'cliente', 'contraria' => 'parte contrária'][$p->lado] ?? 'terceiro';
            $n[$lado] = ($n[$lado] ?? 0) + 1;
            $trocas[$nome] = '['.$lado.($n[$lado] > 1 ? ' '.$n[$lado] : '').']';
        }

        return $trocas;
    }

    private function ultima(int $pecaId): object
    {
        return DB::table('jr_peca_versoes')->where('peca_id', $pecaId)->orderByDesc('versao')->first() ?? throw new DomainException('A peça ainda não tem texto.');
    }

    private function peca(Caso $c, int $id, bool $trava = true): object
    {
        return DB::table('jr_pecas')->where('caso_id', $c->id)->where('id', $id)->when($trava, fn ($q) => $q->lockForUpdate())->first() ?? throw new DomainException('Peça não encontrada.');
    }
}
