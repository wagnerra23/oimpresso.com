<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/**
 * Uma mudança por vez na mesma OS (M34, P16). Quem chega em segundo espera o primeiro terminar e só então confere
 * como a OS ficou: sem isto, as duas telas decidem pelo que leram antes e uma apaga o que a outra fez.
 *
 * A trava vale até o fim da transação de quem chama, e precisa ser a primeira leitura dela.
 */
final class UmaPorVez
{
    public const FECHADA = 'Esta OS já foi concluída ou cancelada: a venda e o estoque dela já foram lançados. Abra outra OS para o serviço a mais.';

    private const MUDOU = 'Esta OS mudou em outra tela agora mesmo. Atualize a página para ver como ficou.';

    /** Só a trava, para quem já sabe o que vai fazer (devolver peça de OS cancelada ou excluída, por exemplo). */
    public static function travar(int $businessId, int $osId): void
    {
        DB::table('service_orders')->where('business_id', $businessId)->where('id', $osId)->lockForUpdate()->value('id');
    }

    /** Trava a OS e devolve como ela está agora; recusa a que já foi concluída, cobrada ou cancelada. */
    public static function aberta(int $businessId, int $osId): ServiceOrder
    {
        $os = self::ler($businessId, $osId);
        if ($os->itensFechados()) {
            throw new RegraDaOficina(self::FECHADA);
        }

        return $os;
    }

    /**
     * Mexer nos itens: com a OS travada e só se ela seguir aberta. `$os` passa a ter os dados de agora.
     *
     * @template T
     * @param Closure(): T $mudar
     * @return T
     */
    public static function comAbertaTravada(ServiceOrder $os, Closure $mudar): mixed
    {
        return DB::transaction(function () use ($os, $mudar): mixed {
            $agora = self::aberta((int) $os->business_id, (int) $os->id);
            $os->setRawAttributes($agora->getAttributes(), true);

            return $mudar();
        });
    }

    /** Gravar por cima do que esta tela leu: recusa se a OS andou, foi cobrada ou cancelada nesse meio tempo. */
    public static function conferir(ServiceOrder $os): void
    {
        $agora = self::ler((int) $os->business_id, (int) $os->id);
        foreach (['status', 'current_stage_id', 'transaction_id'] as $campo) {
            if ((string) $agora->getRawOriginal($campo) !== (string) $os->getRawOriginal($campo)) {
                throw new RegraDaOficina(self::MUDOU);
            }
        }
    }

    /** Rede de todo caminho que grava situação ou etapa pelo model: não passa por cima de outra tela. */
    public static function antesDeGravar(ServiceOrder $os): void
    {
        if (! $os->isDirty(['status', 'current_stage_id'])) {
            return;
        }
        $agora = DB::table('service_orders')->where('business_id', $os->business_id)->where('id', $os->id)->lockForUpdate()->first(['status', 'current_stage_id']);
        $aqui = $os->getAttributes();
        foreach ($agora === null ? [] : ['status', 'current_stage_id'] as $campo) {
            // Campo que este objeto nem carregou não dá para comparar. E já estar como esta tela quer não é conflito:
            // quem gera a venda confere de novo que ela é uma só.
            if (array_key_exists($campo, $aqui) && ! in_array((string) $agora->{$campo}, [(string) $os->getRawOriginal($campo), (string) $aqui[$campo]], true)) {
                throw new RegraDaOficina(self::MUDOU);
            }
        }
    }

    /** O filtro `unidade` também sai: quem dá entrada na compra pode ser de outra unidade, e a rota já conferiu quem abriu a OS. */
    private static function ler(int $businessId, int $osId): ServiceOrder
    {
        return ServiceOrder::withoutGlobalScopes(['business_id', 'unidade']) // SUPERADMIN: empresa da OS ou do item já carregado, explícita
            ->where('business_id', $businessId)->lockForUpdate()->findOrFail($osId);
    }
}
