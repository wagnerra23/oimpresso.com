<?php

namespace App\Http\Controllers;

use App\Warranty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Yajra\DataTables\Facades\DataTables;

class WarrantyController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return mixed Inertia (tela Produto/Cadastros) · JSON do DataTables · 302 com `?classico=1`
     */
    public function index()
    {
        if (! auth()->user()->can('warranty.view') && ! auth()->user()->can('warranty.create')) {
            abort(403, 'Unauthorized action.');
        }

        // F5 (2026-12-17): a Blade saiu; `?classico=1` volta para a tela React.
        if (request()->has('classico')) {
            return redirect(request()->fullUrlWithoutQuery('classico'));
        }

        $business_id = request()->session()->get('user.business_id');

        // JSON do DataTables: só para quem pede AJAX sem ser visita Inertia (§5 2026-09-08).
        if (request()->ajax() && ! request()->header('X-Inertia')) {
            $warranties = Warranty::where('business_id', $business_id)
                         ->select(['id', 'name', 'description', 'duration', 'duration_type']);

            return Datatables::of($warranties)
                ->addColumn(
                    'action',
                    '<button data-href="{{action(\'App\Http\Controllers\WarrantyController@edit\', [$id])}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary btn-modal" data-container=".view_modal"><i class="glyphicon glyphicon-edit"></i> @lang("messages.edit")</button>'
                 )
                 ->removeColumn('id')
                 ->editColumn('duration', function ($row) {
                     return $row->duration.' '.__('lang_v1.'.$row->duration_type);
                 })
                 ->rawColumns(['action'])
                 ->make(true);
        }

        // Playbook Produto · thread 03: a visita abre Produto/Cadastros nesta aba.
        return Inertia::render('Produto/Cadastros/Index', app(UnitController::class)->propsCadastros('garantias'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('warranty.create')) {
            abort(403, 'Unauthorized action.');
        }

        return view('warranties.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('warranty.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        try {
            $input = $request->only(['name', 'description', 'duration', 'duration_type']);
            $input['business_id'] = $business_id;

            $status = Warranty::create($input);

            $output = ['success' => true,
                'msg' => __('lang_v1.added_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Warranty  $warranty
     * @return \Illuminate\Http\Response
     */
    public function show(Warranty $warranty)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Warranty  $warranty
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('warranty.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $warranty = Warranty::where('business_id', $business_id)->find($id);

            return view('warranties.edit')
                ->with(compact('warranty'));
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Warranty  $warranty
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('warranty.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            try {
                $input = $request->only(['name', 'description', 'duration', 'duration_type']);

                $warranty = Warranty::where('business_id', $business_id)->findOrFail($id);

                $warranty->update($input);

                $output = ['success' => true,
                    'msg' => __('lang_v1.updated_success'),
                ];
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Exclui a garantia da empresa da sessão, se nada a usa (JSON da tela Cadastros de Apoio).
     *
     * @return array<string, mixed>
     */
    public function destroy(int|string $id): array
    {
        if (! auth()->user()->can('warranty.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (! request()->ajax()) {
            abort(404);
        }

        try {
            $business_id = (int) request()->session()->get('user.business_id');
            $warranty = Warranty::where('business_id', $business_id)->findOrFail($id);

            // Grupo 5 (Cadastros de Apoio): a garantia só sai se nada a usa. Produto, item já vendido
            // (sell_line_warranties) e OS de reparo (transactions.repair_warranty_id) apontam pelo id, e a
            // OS imprime o nome por join: apagar deixaria o histórico sem o prazo. Mesma regra da marca.
            $produtos = \App\Product::where('business_id', $business_id)->where('warranty_id', $warranty->id)->count();
            $vendidos = DB::table('sell_line_warranties')->where('warranty_id', $warranty->id)->count();
            $ordens = DB::table('transactions')->where('business_id', $business_id)->where('repair_warranty_id', $warranty->id)->count();
            $usos = array_filter([
                $produtos ? "{$produtos} produto(s)" : null,
                $vendidos ? "{$vendidos} item(ns) já vendido(s)" : null,
                $ordens ? "{$ordens} ordem(ns) de serviço" : null,
            ]);
            if ($usos) {
                return ['success' => false, 'em_uso' => $produtos + $vendidos + $ordens,
                    'msg' => 'Esta garantia está em uso: '.implode(', ', $usos).'. Nada foi excluído.',
                ];
            }

            $warranty->delete();

            return ['success' => true, 'msg' => 'Garantia excluída.'];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            abort(404);
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }
    }
}
