<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** O que as telas da gestão têm em comum: empresa da sessão, mês da URL e recusa com mensagem. */
abstract class GestaoController extends Controller
{
    protected function biz(): int
    {
        return (int) session('user.business_id');
    }

    protected function mes(mixed $m): CarbonImmutable
    {
        return is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? CarbonImmutable::parse("{$m}-01") : CarbonImmutable::now()->startOfMonth();
    }

    /** Regra recusada volta para a tela como erro; a ação devolve a mensagem de sucesso. */
    protected function tentar(\Closure $acao): RedirectResponse
    {
        try {
            return back()->with('success', $acao());
        } catch (DomainException $e) {
            return back()->withErrors(['gestao' => $e->getMessage()]);
        }
    }

    /** Campo de data que chega como lista (`de[]=...`) é recusado antes das regras que comparam datas. */
    protected function semListas(Request $request, string ...$campos): void
    {
        foreach ($campos as $c) {
            if (is_array($request->input($c))) {
                throw ValidationException::withMessages([$c => 'Informe uma data.']);
            }
        }
    }

    protected function csv(string $conteudo, string $nome): Response
    {
        return response($conteudo, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$nome}\""]);
    }

    protected function pessoas(?array $so = null): Collection
    {
        return DB::table('users')->where('business_id', $this->biz())->whereNull('deleted_at')->where('status', 'active')->where('user_type', 'user')
            ->when($so !== null, fn ($q) => $q->whereIn('id', $so))->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['id' => $u->id, 'nome' => trim("{$u->first_name} {$u->last_name}")]);
    }

    protected function categorias(string $tipo): Collection
    {
        return DB::table('categories')->where('business_id', $this->biz())->where('category_type', $tipo)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name as nome']);
    }
}
