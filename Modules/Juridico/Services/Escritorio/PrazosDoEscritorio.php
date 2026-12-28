<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Notifications\PrazoDoEscritorio;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Modules\Juridico\Services\RegistroDeAcesso;

/** Prazo do escritório: conta com o feriado do tribunal, segunda conferência, comprovante, cancelamento e aviso ao advogado. */
final class PrazosDoEscritorio
{
    public function __construct(private readonly CalculadoraDePrazo $calc, private readonly RegistroDeAcesso $registro, private readonly FuncoesDaEmpresa $funcoes, private readonly EquipeDoEscritorio $equipe) {}

    /** Feriados que o escritório cadastrou: os de todos e os do tribunal do processo. @return list<string> */
    public function feriados(int $businessId, ?string $tribunal): array
    {
        return DB::table('jr_feriados')->where('business_id', $businessId)->whereIn('tribunal', array_unique(['', (string) $tribunal]))->pluck('dia')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    public function tribunalDo(Caso $c): ?string
    {
        return DB::table('jr_processos')->where('caso_id', $c->id)->orderByRaw("tipo = 'principal' DESC")->value('tribunal');
    }

    /** @param  array{tipo: string, descricao: string, inicio: string, dias: int, tribunal?: ?string, responsavel_id?: ?int}  $d */
    public function criar(Caso $c, array $d, ?Authenticatable $quem): Prazo
    {
        $contagem = (string) config("juridico.tipos_prazo.{$d['tipo']}.contagem") ?: throw new DomainException('Escolha o tipo do prazo.');
        $biz = (int) $c->business_id;
        $resp = $d['responsavel_id'] ?? $this->equipe->responsavel($c);
        $resp !== null && $this->equipe->daCasa($biz, $resp);
        $resp !== null && $this->equipe->recusarBarrado($c, $resp);
        $p = Prazo::query()->create(['business_id' => $biz, 'caso_id' => $c->id, 'tipo' => $d['tipo'], 'descricao' => mb_substr(trim($d['descricao']), 0, 160), 'inicio' => $d['inicio'], 'dias' => $d['dias'], 'contagem' => $contagem,
            'vence_em' => $this->calc->vencimento(CarbonImmutable::parse($d['inicio']), $d['dias'], $contagem, $this->feriados($biz, $d['tribunal'] ?? $this->tribunalDo($c)))->toDateString(),
            'created_by' => $quem !== null ? (int) $quem->getAuthIdentifier() : null]);
        $p->forceFill(['responsavel_id' => $this->equipe->hoje($biz, $resp, null, (int) $c->contact_id)])->save();
        $this->registro->doCaso($c, $quem, 'prazo_criado', ['prazo_id' => $p->id]);

        return $p;
    }

    /** Outra pessoa confere a data. Quem lançou não confere o próprio prazo. */
    public function conferir(Caso $c, Prazo $p, Authenticatable $quem): void
    {
        $this->equipe->recusarEstagiario($quem, (int) $c->id);
        if ((int) $p->created_by === (int) $quem->getAuthIdentifier()) {
            throw new DomainException('Quem lançou não confere. Peça a outra pessoa.');
        }
        if ($p->conferido_em === null) {
            $p->forceFill(['conferido_por' => (int) $quem->getAuthIdentifier(), 'conferido_em' => now()])->save();
            $this->registro->doCaso($c, $quem, 'prazo_conferido', ['prazo_id' => $p->id]);
        }
    }

    public function cumprir(Caso $c, Prazo $p, Authenticatable $quem, ?string $protocolo = null, ?UploadedFile $arquivo = null): void
    {
        $this->equipe->recusarEstagiario($quem, (int) $c->id);
        if ($p->cumprido_em !== null) {
            return;
        }
        $biz = (int) $c->business_id;
        if ($p->conferido_em === null && $this->funcoes->ligada($biz, 'juridico', 'dupla_conferencia')) {
            throw new DomainException('Falta outra pessoa conferir este prazo.');
        }
        if ($protocolo === null && $arquivo === null && $this->funcoes->ligada($biz, 'juridico', 'comprovante')) {
            throw new DomainException('Informe o protocolo ou anexe o comprovante.');
        }
        $caminho = $arquivo?->storeAs('juridico/comprovantes/'.$biz.'/'.$c->id, Str::random(32).'.'.$arquivo->extension(), ['disk' => (string) config('juridico.disco')]);
        $p->forceFill(['cumprido_em' => now(), 'cumprido_por' => (int) $quem->getAuthIdentifier(), 'protocolo' => $protocolo !== null ? mb_substr(trim($protocolo), 0, 80) : null, 'comprovante' => $caminho ?: null])->save();
        $this->registro->doCaso($c, $quem, 'prazo_cumprido', ['prazo_id' => $p->id]);
    }

    /** Prazo lançado errado sai das listas e dos avisos, com quem, quando e por quê. Não se apaga. */
    public function cancelar(Caso $c, Prazo $p, Authenticatable $quem, string $motivo): void
    {
        $this->equipe->recusarEstagiario($quem, (int) $c->id);
        if ($p->cumprido_em !== null) {
            throw new DomainException('Prazo cumprido não se cancela.');
        }
        if (mb_strlen(trim($motivo)) < 5) {
            throw new DomainException('Escreva por que o prazo está sendo cancelado.');
        }
        $p->forceFill(['cancelado_em' => now(), 'cancelado_por' => (int) $quem->getAuthIdentifier(), 'motivo_cancelamento' => mb_substr(trim($motivo), 0, 255)])->save();
        $this->registro->doCaso($c, $quem, 'prazo_cancelado', ['prazo_id' => $p->id]);
    }

    public function comprovante(Prazo $p): ?string
    {
        return $p->comprovante !== null && Storage::disk((string) config('juridico.disco'))->exists($p->comprovante) ? $p->comprovante : null;
    }

    /**
     * Aviso dentro do sistema, para quem responde hoje, todo dia até alguém marcar como cumprido.
     *
     * @return int quantos avisos novos
     */
    public function avisar(int $businessId): int
    {
        if (! $this->funcoes->ligada($businessId, 'juridico', 'aviso_advogado')) {
            return 0;
        }
        $n = 0;
        // SUPERADMIN: comando sem sessão; a empresa filtra cada consulta.
        $l = Prazo::withoutGlobalScopes()->where('business_id', $businessId)->whereNull('cumprido_em')->whereNull('cancelado_em')
            ->where('vence_em', '<=', today()->addDays((int) $this->funcoes->ajuste($businessId, 'juridico', 'aviso_advogado', 'dias'))->toDateString())->orderBy('vence_em')->get();
        $casos = Caso::withoutGlobalScopes()->where('business_id', $businessId)->where('origem', Caso::ORIGEM_ESCRITORIO)->where('situacao', '!=', 'encerrado')->whereIn('id', $l->pluck('caso_id')->unique())->get()->keyBy('id'); // SUPERADMIN: idem.
        foreach ($l as $p) {
            $c = $casos->get($p->caso_id);
            $quem = $c === null ? null : $this->equipe->hoje($businessId, $p->responsavel_id ?? $this->equipe->responsavel($c), null, (int) $c->contact_id);
            $u = $quem === null ? null : User::query()->where('business_id', $businessId)->find($quem);
            $chave = 'prazo:'.$p->id.':'.today()->toDateString();
            if ($u === null || $u->notifications()->where('type', PrazoDoEscritorio::class)->where('data->chave', $chave)->exists()) {
                continue;
            }
            $u->notify(new PrazoDoEscritorio($chave, (int) $c->id, (string) $p->vence_em->toDateString()));
            $n++;
        }

        return $n;
    }
}
