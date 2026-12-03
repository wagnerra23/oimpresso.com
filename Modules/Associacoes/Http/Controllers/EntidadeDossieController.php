<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Services\BibliotecaDeLeis;
use Modules\Associacoes\Services\DossieDaEntidade;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Dossiê da entidade (US-ASSOC-028 · protótipo PlatEntidadeDossie): a visão da plataforma de uma
 * entidade do mapeamento (`assoc_mapa`) que ainda não é cliente. Mesmos blocos na tela e no PDF A4,
 * montados pelo {@see DossieDaEntidade}. Só o superadmin, e só a linha da empresa da sessão
 * (ADR 0093): id de outra empresa responde 404. Quando a entidade vira cliente (ficha em
 * `assoc_associacoes` com o mesmo CNPJ), o dossiê aponta para o da empresa dela.
 */
class EntidadeDossieController extends Controller
{
    public function __construct(private readonly BibliotecaDeLeis $leis) {}

    public function show(Request $request, int $id): Response
    {
        $dossie = $this->dossie($request, $id);

        return Inertia::render('Associacoes/EntidadeDossie', [
            'dossie' => $dossie,
            'urls' => [
                'pdf' => route('associacoes.mapa.dossie.pdf', ['id' => $id], false),
                'mapa' => route('associacoes.mapa', [], false),
            ],
        ]);
    }

    public function pdf(Request $request, int $id): HttpResponse
    {
        $dossie = $this->dossie($request, $id);
        $nome = 'dossie-'.(Str::slug((string) $dossie['entidade']['titulo']) ?: 'entidade').'.pdf';

        return Pdf::loadView('associacoes::pdf.dossie-entidade', ['d' => $dossie])
            ->setPaper('a4')
            ->download($nome);
    }

    /** @return array<string, mixed> */
    private function dossie(Request $request, int $id): array
    {
        abort_unless((bool) $request->user()?->can('superadmin'), 403);
        abort_unless(Schema::hasTable('assoc_mapa'), 404);
        $biz = (int) $request->session()->get('user.business_id');
        $linha = DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($linha === null, 404);

        $uf = $linha->uf !== null && $linha->uf !== '' ? (string) $linha->uf : null;
        $leis = $this->leis->daAssociacao(BibliotecaDeLeis::empresaCentral() ?? $biz, (string) ($linha->cidade ?? ''), $uf);
        // Sem UF no mapa, o daAssociacao assume SC; para a entidade, sem UF não há lei estadual.
        if ($uf === null) {
            $leis['estadual'] = [];
        }

        return DossieDaEntidade::montar((array) $linha, $leis, $this->cliente($biz, (string) ($linha->cnpj ?? '')));
    }

    /** @return array{id: int}|null ficha de associação (cliente) com o mesmo CNPJ, na empresa da sessão */
    private function cliente(int $biz, string $cnpj): ?array
    {
        $digitos = preg_replace('/\D/', '', $cnpj);
        if ($digitos === '' || ! Schema::hasTable('assoc_associacoes')) {
            return null;
        }
        $id = DB::table('assoc_associacoes')->where('business_id', $biz)->whereNotNull('cnpj')->get(['id', 'cnpj'])
            ->first(fn ($a) => preg_replace('/\D/', '', (string) $a->cnpj) === $digitos)?->id;

        return $id !== null ? ['id' => (int) $id] : null;
    }
}
