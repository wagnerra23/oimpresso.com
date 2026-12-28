<?php

namespace Modules\VozDoCliente\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSinalRequest extends FormRequest
{
    public function authorize(): bool
    {
        // ADR 0495 (US-VOZDOCLIENTE-005): todo usuário logado pode abrir chamado, sem pacote nem
        // permissão — "o cliente vai poder abrir um chamado de suporte sempre" ([W] 2026-12-11).
        return auth()->check();
    }

    /** Tipos aceitos no botão "Reclamar ou sugerir". */
    public const TIPOS = ['problema', 'sugestao', 'elogio'];

    public const MAX_FOTOS = 3;

    public function rules(): array
    {
        return [
            // 2000 é generoso de propósito: cortar o relato pela metade perde
            // exatamente o detalhe que torna o sinal acionável.
            'texto'      => ['required', 'string', 'min:5', 'max:2000'],
            'severidade' => ['nullable', 'integer', 'between:0,4'],
            // Vem do front (a URL onde a pessoa estava), não digitada.
            'url_vista'  => ['nullable', 'string', 'max:500'],
            // Ausente = problema (contrato anterior ao botão continua valendo).
            'tipo'       => ['nullable', 'string', 'in:' . implode(',', self::TIPOS)],
            // `data-screen-label` da tela — também vem do front, não digitado.
            'tela'       => ['nullable', 'string', 'max:120'],
            // Nome do módulo no menu — também vem do front.
            'modulo'     => ['nullable', 'string', 'max:40'],
            'documento'  => ['nullable', 'string', 'max:40'],
            'fotos'      => ['nullable', 'array', 'max:' . self::MAX_FOTOS],
            'fotos.*'    => ['file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'texto.required'   => 'Escreva o que aconteceu.',
            'texto.min'        => 'Conte um pouco mais — com poucas palavras não dá pra investigar.',
            'texto.max'        => 'Relato muito longo. Resuma em até 2000 caracteres.',
            'severidade.between' => 'A severidade vai de 0 (incômodo) a 4 (impede trabalhar).',
            'fotos.max'        => 'São no máximo ' . self::MAX_FOTOS . ' fotos.',
            'fotos.*.max'      => 'A foto passa de 5 MB. Escolha uma menor.',
            'fotos.*.uploaded' => 'A foto não chegou inteira. Tente de novo ou escolha uma menor.',
            'fotos.*.mimetypes' => 'Só dá para anexar foto ou imagem da tela.',
            'documento.max'    => 'O número do pedido, OS ou nota tem no máximo 40 letras.',
            'tipo.in'          => 'Escolha Problema, Sugestão ou Elogio.',
        ];
    }
}
