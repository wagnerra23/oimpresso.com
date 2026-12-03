<?php

namespace Modules\Juridico\Http\Controllers;

use App\Contact;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Modo escritório do Juridico (AdvPerícia · US-JURIDICO-013/014 · ADR 0468).
 *
 *  - index: caixa de casos do escritório (PT-01), só `origem = escritorio` da empresa da sessão;
 *  - show:  o caso (PT-03) com as abas do lote J2. Cada onda preenche a sua aba; sem dado, a aba diz o que falta.
 *
 * O caso da associação (J1) nunca aparece aqui, e o do escritório nunca aparece na caixa do J1.
 */
class EscritorioController extends Controller
{
    /** Abas do caso; cada uma é preenchida por uma onda do lote J2 (LOTE-J2.md). */
    public const ABAS = [
        'visao' => 'Visão geral',
        'provas' => 'Provas',
        'matriz' => 'Matriz',
        'lacunas' => 'Lacunas',
        'tempo' => 'Linha do tempo',
        'dossie' => 'Dossiê',
    ];

    public function __construct(private readonly JuridicoAcesso $acesso) {}

    public function index(Request $request): Response
    {
        $casos = $this->acesso->casosDoEscritorio()->orderByDesc('id')->get();
        $nomes = $this->nomesDosClientes((int) $request->session()->get('user.business_id'), $casos->pluck('contact_id')->filter()->all());

        return Inertia::render('Juridico/Escritorio', [
            'aviso' => (string) config('juridico.aviso_oab'),
            'casos' => $casos->map(fn (Caso $c) => [
                'id' => $c->id,
                'cliente' => $nomes[$c->contact_id] ?? '—',
                'beneficio' => (string) (config('juridico.beneficios_alvo')[$c->beneficio_alvo] ?? '—'),
                'situacao' => (string) (config('juridico.situacoes_caso')[$c->situacao] ?? $c->situacao),
                'aberto_em' => $c->created_at?->toDateString(),
            ])->values(),
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $nomes = $this->nomesDosClientes((int) $request->session()->get('user.business_id'), [(int) $caso->contact_id]);

        return Inertia::render('Juridico/EscritorioCaso', [
            'aviso' => (string) config('juridico.aviso_oab'),
            'caso' => [
                'id' => $caso->id,
                'cliente' => $nomes[$caso->contact_id] ?? '—',
                'beneficio' => (string) (config('juridico.beneficios_alvo')[$caso->beneficio_alvo] ?? '—'),
                'situacao' => (string) (config('juridico.situacoes_caso')[$caso->situacao] ?? $caso->situacao),
            ],
            'abas' => collect(self::ABAS)->map(fn ($rotulo, $chave) => ['chave' => $chave, 'rotulo' => $rotulo])->values(),
            'aba' => array_key_exists((string) $request->query('aba'), self::ABAS) ? (string) $request->query('aba') : 'visao',
        ]);
    }

    /**
     * Nome do cliente pelo Model do dono (contacts é núcleo), sempre filtrado pela empresa da sessão.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomesDosClientes(int $businessId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Contact::query()->where('business_id', $businessId)->whereIn('id', $ids)->pluck('name', 'id')->map('strval')->all();
    }
}
