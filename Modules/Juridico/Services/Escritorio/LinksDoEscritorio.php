<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\RegistroDeAcesso;

/** Links sem login: o cliente acompanha o caso, a pessoa manda o pré-cadastro e o correspondente entrega a diligência. */
final class LinksDoEscritorio
{
    private const FUNCAO = ['cliente' => 'portal_cliente', 'cadastro' => 'pre_cadastro', 'diligencia' => 'correspondente'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly RegistroDeAcesso $registro, private readonly HonorariosDoCaso $honorarios) {}

    /** Um link por alvo: gerar outro derruba o anterior. */
    public function gerar(int $businessId, string $tipo, ?int $alvoId, int $dias, int $autorId): string
    {
        $this->funcoes->exigir($businessId, 'juridico', self::FUNCAO[$tipo]);
        $token = Str::random(48);
        DB::transaction(function () use ($businessId, $tipo, $alvoId, $dias, $autorId, $token) {
            $alvoId !== null && $this->revogar($businessId, $tipo, $alvoId);
            DB::table('jr_links')->insert(['business_id' => $businessId, 'tipo' => $tipo, 'alvo_id' => $alvoId, 'token_hash' => hash('sha256', $token), 'expira_em' => now()->addDays($dias), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        });

        return route('juridico.link.'.$tipo, $token);
    }

    public function revogar(int $businessId, string $tipo, int $alvoId): int
    {
        return DB::table('jr_links')->where('business_id', $businessId)->where('tipo', $tipo)->where('alvo_id', $alvoId)->whereNull('revogado_em')->update(['revogado_em' => now(), 'updated_at' => now()]);
    }

    /** O link vivo, com a função ainda ligada; senão, null. */
    public function abrir(string $token, string $tipo): ?object
    {
        $l = DB::table('jr_links as l')->join('business as b', 'b.id', '=', 'l.business_id')->where('l.token_hash', hash('sha256', $token))->where('l.tipo', $tipo)->whereNull('l.revogado_em')->where('l.expira_em', '>', now())->first(['l.*', 'b.name as escritorio']);

        return $l !== null && $this->funcoes->ligada((int) $l->business_id, 'juridico', self::FUNCAO[$tipo]) ? $l : null;
    }

    /** O que o cliente vê: etapa explicada, próximos compromissos e o que o advogado escreveu para ele. Nunca o andamento cru. */
    public function visaoDoCliente(object $l): ?array
    {
        // SUPERADMIN: página sem sessão; empresa e caso vêm do link.
        $c = Caso::withoutGlobalScopes()->where('business_id', (int) $l->business_id)->find((int) $l->alvo_id);
        if ($c === null) {
            return null;
        }
        $e = (array) config('juridico.etapas');

        return ['escritorio' => $l->escritorio, 'nome' => Str::before((string) DB::table('contacts')->where('business_id', $c->business_id)->where('id', $c->contact_id)->value('name'), ' '),
            'etapa' => $c->situacao === 'encerrado' ? 'Encerrado' : (string) ($e[$c->etapa]['rotulo'] ?? 'Em andamento'), 'explica' => $c->situacao === 'encerrado' ? 'O caso terminou. Dúvidas, fale com o escritório.' : (string) ($e[$c->etapa]['cliente'] ?? ''),
            'proximos' => DB::table('jr_compromissos')->where('caso_id', $c->id)->whereIn('tipo', ['audiencia', 'pericia', 'reuniao'])->whereNull('cancelado_em')->where('inicio', '>=', now()->startOfDay())->orderBy('inicio')->limit(5)->get()
                ->map(fn ($x) => ['tipo' => (string) config('juridico.compromissos.'.$x->tipo), 'quando' => Carbon::parse($x->inicio)->format('d/m/Y \à\s H:i'), 'local' => $x->local, 'link' => $x->link, 'levar' => $x->levar])->all(),
            'novidades' => DB::table('jr_andamentos')->where('caso_id', $c->id)->whereNotNull('para_cliente')->orderByDesc('quando')->limit(30)->get()->map(fn ($a) => ['dia' => Carbon::parse($a->quando)->format('d/m/Y'), 'texto' => $a->para_cliente])->all()];
    }

    /** @param  array{nome: string, celular: string, documento?: ?string, relato: string}  $d  @param  list<UploadedFile>  $arquivos */
    public function receberCadastro(object $l, array $d, array $arquivos): void
    {
        if (count($arquivos) > 6) {
            throw new DomainException('Envie até 6 arquivos.');
        }
        $biz = (int) $l->business_id;
        $disco = (string) config('juridico.disco');
        $salvos = [];
        foreach ($arquivos as $a) {
            $salvos[] = ['nome' => mb_substr($a->getClientOriginalName(), 0, 120), 'caminho' => (string) $a->storeAs("juridico/cadastros/{$biz}/{$l->id}", Str::random(32).'.'.$a->extension(), ['disk' => $disco])];
        }
        try {
            DB::transaction(function () use ($l, $d, $salvos, $biz) {
                if (DB::table('jr_links')->where('id', $l->id)->whereNull('usado_em')->update(['usado_em' => now(), 'revogado_em' => now(), 'updated_at' => now()]) !== 1) {
                    throw new DomainException('Este cadastro já foi enviado.');
                }
                DB::table('jr_cadastros')->insert(['business_id' => $biz, 'link_id' => $l->id, 'dados' => Crypt::encryptString((string) json_encode($d, JSON_UNESCAPED_UNICODE)), 'arquivos' => json_encode($salvos, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (\Throwable $e) {
            Storage::disk($disco)->delete(array_column($salvos, 'caminho'));
            throw $e;
        }
    }

    /** Aceita o pré-cadastro: usa o cliente que já existe com o mesmo CPF ou celular, ou cria um. @return int o contato */
    public function aceitarCadastro(int $businessId, int $id, int $autorId): int
    {
        return DB::transaction(function () use ($businessId, $id, $autorId) {
            $x = DB::table('jr_cadastros')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Cadastro não encontrado.');
            if ($x->situacao !== 'novo') {
                throw new DomainException('Este cadastro já foi decidido.');
            }
            $d = json_decode(Crypt::decryptString($x->dados), true);
            $doc = (string) preg_replace('/\D/', '', (string) ($d['documento'] ?? ''));
            $tel = (string) preg_replace('/\D/', '', (string) $d['celular']);
            $c = DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('type', ['customer', 'both'])
                ->where(fn ($q) => $q->when(strlen($doc) >= 11, fn ($w) => $w->orWhereRaw("REPLACE(REPLACE(REPLACE(COALESCE(cpf_cnpj, tax_number, ''), '.', ''), '-', ''), '/', '') = ?", [$doc]))->orWhere(fn ($w) => $w->where('mobile', $tel)->where('name', $d['nome'])))->value('id')
                ?? DB::table('contacts')->insertGetId(['business_id' => $businessId, 'type' => 'customer', 'name' => $d['nome'], 'mobile' => $tel, 'cpf_cnpj' => $doc ?: null, 'tax_number' => $doc ?: null, 'contact_status' => 'active', 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('jr_cadastros')->where('id', $id)->update(['situacao' => 'aceito', 'contact_id' => $c, 'updated_at' => now()]);

            return (int) $c;
        });
    }

    /** Recusado: os dados e os arquivos da pessoa são apagados (LGPD, art. 15 e 16). */
    public function recusarCadastro(int $businessId, int $id): void
    {
        $x = DB::table('jr_cadastros')->where('business_id', $businessId)->where('id', $id)->where('situacao', 'novo')->first() ?? throw new DomainException('Cadastro não encontrado ou já decidido.');
        Storage::disk((string) config('juridico.disco'))->delete(array_column((array) json_decode((string) $x->arquivos, true), 'caminho'));
        DB::table('jr_cadastros')->where('id', $id)->update(['situacao' => 'recusado', 'dados' => Crypt::encryptString('{}'), 'arquivos' => '[]', 'updated_at' => now()]);
    }

    /** @return array{id: int, link: string} */
    public function diligencia(Caso $c, string $correspondente, string $pedido, Carbon $ate, ?float $valor, Authenticatable $quem): array
    {
        if (trim($correspondente) === '' || mb_strlen(trim($pedido)) < 10 || $ate->copy()->endOfDay()->isPast()) {
            throw new DomainException('Informe quem vai, o que fazer e até quando.');
        }
        $id = (int) DB::table('jr_diligencias')->insertGetId(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'correspondente' => trim($correspondente), 'pedido' => trim($pedido), 'ate' => $ate->toDateString(), 'valor' => $valor, 'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now(), 'updated_at' => now()]);
        $this->registro->doCaso($c, $quem, 'diligencia_pedida', ['diligencia_id' => $id]);

        return ['id' => $id, 'link' => $this->gerar((int) $c->business_id, 'diligencia', $id, (int) max(1, today()->diffInDays($ate)) + 15, (int) $quem->getAuthIdentifier())];
    }

    public function entregar(object $l, string $relato, ?float $despesas, ?UploadedFile $arquivo): void
    {
        $caminho = $arquivo?->storeAs('juridico/diligencias/'.$l->business_id.'/'.$l->alvo_id, Str::random(32).'.'.$arquivo->extension(), ['disk' => (string) config('juridico.disco')]);
        if (mb_strlen(trim($relato)) < 5 || ($despesas !== null && $despesas < 0)
            || DB::table('jr_diligencias')->where('id', (int) $l->alvo_id)->where('business_id', (int) $l->business_id)->where('situacao', 'pedida')->update(['situacao' => 'entregue', 'relato' => trim($relato), 'despesas' => $despesas, 'arquivo' => $caminho ?: null, 'entregue_em' => now(), 'updated_at' => now()]) !== 1) {
            $caminho && Storage::disk((string) config('juridico.disco'))->delete($caminho);
            throw new DomainException('Conte o que foi feito. Se já entregou, fale com o escritório.');
        }
    }

    /** O escritório confere a prestação de contas; o combinado e as despesas viram custo do caso, uma vez. */
    public function aceitarDiligencia(Caso $c, int $id, Authenticatable $quem, bool $reembolsavel): float
    {
        return DB::transaction(function () use ($c, $id, $quem, $reembolsavel) {
            $x = DB::table('jr_diligencias')->where('caso_id', $c->id)->where('id', $id)->lockForUpdate()->first();
            if ($x === null || $x->situacao !== 'entregue') {
                throw new DomainException('Esta diligência ainda não foi entregue ou já foi aceita.');
            }
            $v = round((float) $x->valor + (float) $x->despesas, 2);
            $v > 0 && $this->honorarios->despesa($c, 'Diligência de '.$x->correspondente, $v, today(), $reembolsavel, (int) $quem->getAuthIdentifier(), $id);
            DB::table('jr_diligencias')->where('id', $id)->update(['situacao' => 'aceita', 'updated_at' => now()]);
            $this->revogar((int) $c->business_id, 'diligencia', $id);

            return $v;
        });
    }
}
