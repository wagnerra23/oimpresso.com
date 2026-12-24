<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Illuminate\Support\Facades\DB;

/** Em que fila a conversa está, fora da tela: a mesma regra de `CaixaUnificadaController::resolveQueue`. */
final class Filas
{
    /** @var array<int, array<string, object>> */
    private array $lidas = [];

    /** @return array<string, object> as filas da empresa, na ordem do cadastro */
    public function daEmpresa(int $biz): array
    {
        return $this->lidas[$biz] ??= DB::table('whatsapp_queues')->where('business_id', $biz)->orderBy('sort_order')->orderBy('label')->get()
            ->map(function (object $f) {
                $f->trigger_tags = json_decode((string) $f->trigger_tags, true) ?: [];
                $f->members = array_values(array_map('intval', json_decode((string) $f->members, true) ?: []));
                $f->regras = json_decode((string) ($f->regras ?? ''), true) ?: [];

                return $f;
            })->keyBy('slug')->all();
    }

    public function esquecer(): void
    {
        $this->lidas = [];
    }

    public function slugDaConversa(int $biz, int $conversaId, ?string $movidaPara): string
    {
        $filas = $this->daEmpresa($biz);
        if ($movidaPara !== null && isset($filas[$movidaPara])) {
            return $movidaPara;
        }
        $tags = DB::table('whatsapp_conversation_tags as ct')->join('whatsapp_tags as t', 't.id', '=', 'ct.tag_id')
            ->where('ct.conversation_id', $conversaId)->where('t.business_id', $biz)->pluck('t.slug')->all();
        foreach ($filas as $slug => $f) {
            if (array_intersect($tags, $f->trigger_tags) !== []) {
                return (string) $slug;
            }
        }

        return (string) config('whatsapp.default_queue', 'comercial');
    }

    /** @return array<string, mixed> horário, plantão, limite, supervisor e conhecimento da fila */
    public function regras(int $biz, ?string $slug): array
    {
        return $slug === null ? [] : ($this->daEmpresa($biz)[$slug]->regras ?? []);
    }
}
