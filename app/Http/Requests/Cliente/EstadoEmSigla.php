<?php

declare(strict_types=1);

namespace App\Http\Requests\Cliente;

use App\Support\BR\Uf;
use Illuminate\Support\Facades\DB;

/** O campo `state` de quem cadastra ou edita cliente, fornecedor ou lead: entra "Santa Catarina", grava "SC" (ver Uf::doCadastro). */
trait EstadoEmSigla
{
    protected function prepareForValidation(): void
    {
        $estado = $this->estadoDoCadastro();
        if ($estado !== null) {
            $this->merge(['state' => $estado]);
        }
    }

    protected function regraDoEstado(): \Closure
    {
        return fn (string $campo, mixed $valor, \Closure $recusar) => $this->estadoDoCadastro() === null ? $recusar(Uf::RECUSA) : null;
    }

    /** null = o que veio não é um estado, ou não veio nada. */
    private function estadoDoCadastro(): ?string
    {
        $texto = $this->input('state');
        if (! is_string($texto)) {
            return null;
        }
        $id = (int) ($this->route('contact') ?? $this->route('lead') ?? 0);
        $gravado = $id > 0
            ? DB::table('contacts')->where('business_id', (int) $this->session()->get('user.business_id'))->where('id', $id)->first(['state', 'country'])
            : null;
        $pais = $this->has('country') ? $this->input('country') : $gravado?->country;

        return Uf::doCadastro($texto, is_string($pais) ? $pais : '', (string) $gravado?->state);
    }
}
