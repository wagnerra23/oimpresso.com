<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Privacidade;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pedido de exclusão (LGPD, art. 18) no atendimento: some o que identifica a pessoa e o que ela
 * escreveu. Fica só o esqueleto (datas, fila, quantidade), que não identifica ninguém e mantém os
 * números. O cadastro do cliente e as notas fiscais são de outros módulos e têm guarda obrigatória.
 */
final class ApagarDadosDaPessoa
{
    /** @return array{mensagens: int, arquivos: int} */
    public function apagar(int $biz, int $conversaId, int $quem): array
    {
        $c = DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->first();
        abort_if($c === null, 404);
        $midias = DB::table('messages')->where('business_id', $biz)->where('conversation_id', $conversaId)->get(['media_url', 'media_thumbnail_url'])
            ->flatMap(fn (object $m) => [$m->media_url, $m->media_thumbnail_url])->filter()->unique();

        $n = DB::transaction(function () use ($biz, $conversaId, $quem) {
            $n = DB::table('messages')->where('business_id', $biz)->where('conversation_id', $conversaId)
                ->update(['body' => null, 'subject' => null, 'payload' => null, 'media_url' => null, 'media_thumbnail_url' => null, 'media_transcription' => null, 'media_filename' => null, 'provider_message_id' => DB::raw("CONCAT('apagada-', id)"), 'updated_at' => now()]);
            DB::table('conversations')->where('id', $conversaId)->update([
                'contact_name' => 'Pessoa removida', 'customer_external_id' => 'removido-'.$conversaId, 'phone_e164' => null, 'lid' => null, 'bsuid' => null, 'contact_id' => null,
                'last_message_preview' => null, 'status' => 'archived', 'updated_at' => now(),
            ]);
            $atendimentos = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversaId)->pluck('id');
            DB::table('whatsapp_atendimentos')->whereIn('id', $atendimentos)->update(['contact_id' => null, 'solucao' => null, 'respostas_do_formulario' => null]);
            DB::table('whatsapp_apontamentos')->where('business_id', $biz)->whereIn('atendimento_id', $atendimentos)->update(['descricao' => null]);
            foreach (['whatsapp_mensagens_agendadas', 'whatsapp_avisos', 'whatsapp_reminders'] as $t) {
                DB::table($t)->where('business_id', $biz)->where('conversation_id', $conversaId)->delete();
            }
            DB::table('whatsapp_csat_responses')->where('business_id', $biz)->where('conversation_id', $conversaId)->update(['comment' => null]);
            activity('atendimento')->causedBy($quem)->withProperties(['business_id' => $biz, 'conversation_id' => $conversaId, 'mensagens' => $n])->log('Dados da pessoa apagados a pedido dela');

            return $n;
        });

        $arquivos = 0;
        foreach ($midias as $url) {
            $caminho = ltrim((string) $url, '/');
            // Só a pasta de mídia desta empresa (o mesmo formato que a rota de mídia aceita).
            if (str_starts_with($caminho, "whatsapp/{$biz}/") && ! str_contains($caminho, '..') && Storage::disk('public')->exists($caminho)) {
                Storage::disk('public')->delete($caminho);
                $arquivos++;
            }
        }

        return ['mensagens' => $n, 'arquivos' => $arquivos];
    }
}
