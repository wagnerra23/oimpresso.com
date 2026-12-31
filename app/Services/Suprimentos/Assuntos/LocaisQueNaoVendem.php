<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\LocalForaDaVenda;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use Illuminate\Support\Facades\DB;

/** Quais locais só guardam: o depósito de defeito não vende e não é reposto. */
final class LocaisQueNaoVendem extends Assunto
{
    public function regra(): string
    {
        return LocalForaDaVenda::REGRA;
    }

    public function titulo(): string
    {
        return 'Locais que não vendem';
    }

    public function explica(): string
    {
        return 'Marque o depósito de defeito. O que está nele continua no estoque e no valor, mas ninguém vende, e o sistema não compra para ele nem sugere mandar para as lojas.';
    }

    /** A mesma permissão de quem cadastra os locais da empresa. */
    public function permissaoDeMudar(): string
    {
        return 'business_settings.access';
    }

    public function colunas(): array
    {
        return ['local' => ['Local', 'texto'], 'situacao' => ['Situação', 'selo'], 'desde' => ['Marcado em', 'data']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'marcar' => ['rotulo' => 'Não vende', 'confirma' => 'Ninguém mais vende deste local, e ele sai da reposição. As vendas antigas continuam lá e podem ser canceladas.'],
            'voltar' => ['rotulo' => 'Voltar a vender', 'confirma' => 'O que está neste local volta a ser vendido e reposto.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('business_locations as l')->leftJoin(LocalForaDaVenda::TABELA.' as f', fn ($j) => $j->on('f.location_id', '=', 'l.id')->on('f.business_id', '=', 'l.business_id'))
            ->where('l.business_id', $c->empresa)->whereNull('l.deleted_at')->where(fn ($q) => $q->where('l.is_active', 1)->orWhereNotNull('f.id'))
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('l.id', $c->filiais))->orderBy('l.name')->get(['l.id', 'l.name', 'f.id as marca', 'f.created_at as desde'])
            ->map(fn ($l) => ['id' => $l->id, 'local' => $l->name, 'situacao' => $l->marca === null ? ['Vende', 'success'] : ['Não vende', 'warning'],
                'desde' => $l->desde === null ? null : substr((string) $l->desde, 0, 10), 'acoes' => [$l->marca === null ? 'marcar' : 'voltar']]);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $local = (int) $id;
        $c->podeFilial($local) || $this->recusar('Você não cuida deste local.');
        if ($acao === 'voltar') {
            DB::table(LocalForaDaVenda::TABELA)->where('business_id', $c->empresa)->where('location_id', $local)->delete();

            return 'Este local voltou a vender.';
        }
        $sobraOutro = DB::table('business_locations as l')->where('l.business_id', $c->empresa)->where('l.is_active', 1)->whereNull('l.deleted_at')->where('l.id', '<>', $local)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(LocalForaDaVenda::TABELA.' as f')->whereColumn('f.location_id', 'l.id')->where('f.business_id', $c->empresa))->exists();
        if (! $sobraOutro) {
            $this->recusar('Este é o único local que vende. Cadastre ou libere outro antes.');
        }
        // Marcar de novo não cria outro registro nem muda a data.
        DB::table(LocalForaDaVenda::TABELA)->insertOrIgnore(['business_id' => $c->empresa, 'location_id' => $local, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Este local não vende mais.';
    }
}
