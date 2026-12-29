<?php

declare(strict_types=1);

namespace Modules\Crm\Services;

use App\Contact;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Entities\Deal;
use Modules\Crm\Entities\FormularioCaptura;
use Modules\Crm\Services\Vendas\ContatoNovo;

/**
 * Captura de lead pelo formulário público (US-CRM-096).
 *
 * A empresa vem SEMPRE do formulário (resolvido pela chave), nunca do visitante (Tier 0, ADR
 * 0093). O contato é procurado só dentro dessa empresa, por e-mail ou telefone, escrito de qualquer
 * jeito e também entre os leads; se não existir, nasce como cliente do cadastro — o negócio do funil aponta para cliente, não para
 * `contacts.type='lead'`, que segue em depreciação (ADR 0441 §2).
 */
class CapturaDeLead
{
    /** O texto inteiro que o formulário de contato do site aceita. */
    public const MENSAGEM_MAX = 5000;

    public const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    /**
     * @param  array{nome: string, email?: ?string, telefone?: ?string, mensagem?: ?string}  $dados
     * @param  array<string, ?string>  $utm
     */
    public function capturar(FormularioCaptura $form, array $dados, array $utm): Deal
    {
        $biz = (int) $form->business_id;

        return DB::transaction(function () use ($form, $biz, $dados, $utm) {
            $contato = $this->contato($biz, (int) $form->owner_user_id, $dados);

            $aberto = $this->pedidoAberto($form, (int) $contato->id);
            if ($aberto !== null) {
                return $this->somarMensagem($aberto, trim((string) ($dados['mensagem'] ?? '')));
            }

            $titulo = mb_substr('Lead: '.$dados['nome'].' ('.$form->nome.')', 0, 191);
            $mensagem = trim((string) ($dados['mensagem'] ?? ''));

            $novo = Deal::query()->create(array_merge([
                'business_id' => $biz,
                'contact_id' => $contato->id,
                'titulo' => $titulo,
                'stage' => Deal::STAGE_LEAD,
                'origem' => Deal::ORIGEM_FORMULARIO,
                'valor_estimado' => 0,
                'owner_user_id' => (int) $form->owner_user_id,
                'metadata' => array_filter([
                    'formulario_id' => (int) $form->id,
                    'mensagem' => $mensagem !== '' ? mb_substr($mensagem, 0, self::MENSAGEM_MAX) : null,
                ]),
            ], self::utmLimpo($utm)));
            app(ContatoNovo::class)->nasceu($biz, (int) $novo->id, true); // rodízio e primeiro retorno, se ligados

            return $novo;
        });
    }

    /** @return array<string, ?string> só as 5 chaves UTM, aparadas a 120 caracteres */
    public static function utmLimpo(array $utm): array
    {
        $r = [];
        foreach (self::UTM as $c) {
            $v = isset($utm[$c]) && is_string($utm[$c]) ? trim($utm[$c]) : '';
            $r[$c] = $v === '' ? null : mb_substr($v, 0, 120);
        }

        return $r;
    }

    /** Pedido deste contato neste formulário que ninguém atendeu ainda (segue em Lead). */
    private function pedidoAberto(FormularioCaptura $form, int $contatoId): ?Deal
    {
        // SUPERADMIN: rota pública sem sessão; a empresa é a do formulário, no where explícito.
        return Deal::withoutGlobalScopes()
            ->where('business_id', (int) $form->business_id)
            ->whereNull('deleted_at')
            ->where('contact_id', $contatoId)
            ->where('origem', Deal::ORIGEM_FORMULARIO)
            ->where('stage', Deal::STAGE_LEAD)
            ->where('metadata->formulario_id', (int) $form->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    /** O segundo envio do mesmo pedido não vira outro negócio: a mensagem nova entra no que já existe. */
    private function somarMensagem(Deal $deal, string $mensagem): Deal
    {
        $meta = $deal->metadata ?? [];
        $meta['envios'] = (int) ($meta['envios'] ?? 1) + 1;
        $jaTem = trim((string) ($meta['mensagem'] ?? ''));
        if ($mensagem !== '' && ! str_contains($jaTem, $mensagem)) {
            $meta['mensagem'] = mb_substr(trim($jaTem.PHP_EOL.$mensagem), 0, self::MENSAGEM_MAX);
        }
        $deal->metadata = $meta;
        $deal->save();

        return $deal;
    }

    private function contato(int $biz, int $dono, array $dados): Contact
    {
        $email = mb_strtolower(trim((string) ($dados['email'] ?? '')));
        $celular = preg_replace('/\D+/', '', (string) ($dados['telefone'] ?? '')) ?? '';

        // Dois envios ao mesmo tempo esperam um pelo outro aqui: sem a trava, os dois não achavam
        // contato e nasciam dois cadastros. A empresa vem do formulário, nunca do visitante.
        DB::table('business')->where('id', $biz)->lockForUpdate()->value('id');
        $existente = (new ContatoRepetido)->achar($biz, $celular, $email);
        if ($existente) {
            return $existente;
        }

        $novo = new Contact;
        $novo->forceFill([
            'business_id' => $biz,
            'type' => 'customer',
            'name' => mb_substr($dados['nome'], 0, 191),
            'email' => $email !== '' ? $email : null,
            'mobile' => $celular !== '' ? $celular : '0',
            'contact_id' => 'CAP'.random_int(100000, 999999),
            'created_by' => $dono,
        ])->save();

        return $novo;
    }
}
