<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Rascunho;

/**
 * Rascunho do atendimento (PR U2 · U2-05): o que o profissional escreveu fica salvo sozinho enquanto
 * ele digita, e volta se ele fechar a tela no meio. Um por pessoa × paciente, cifrado como o
 * prontuário, e SÓ o autor lê — nem o Responsável técnico. Registrar o atendimento apaga o rascunho.
 */
final class RascunhosDeAtendimento
{
    /** Marca do texto guardado: diz se outra janela da mesma pessoa mexeu nele. */
    private static function versaoDe(?Rascunho $r): string
    {
        return $r === null ? '' : hash_hmac('sha256', $r->evolucao."\0".$r->nota_privada, (string) config('app.key'));
    }

    /**
     * `$base` é a versão que a tela conhecia. Se outra janela mudou ou já registrou, nada é gravado e volta null:
     * o texto das duas continua existindo.
     *
     * @return string|null a versão nova
     */
    public function salvar(User $autor, int $businessId, int $contactId, ?string $evolucao, ?string $nota, ?string $base = null): ?string
    {
        return DB::transaction(function () use ($autor, $businessId, $contactId, $evolucao, $nota, $base) {
            $q = Rascunho::query()->where('business_id', $businessId)->where('user_id', (int) $autor->id)->where('contact_id', $contactId);
            $r = (clone $q)->lockForUpdate()->first();
            if ($base !== null && ! hash_equals(self::versaoDe($r), $base)) {
                return null;
            }
            if (trim((string) $evolucao) === '' && trim((string) $nota) === '') {
                $q->delete();

                return '';
            }
            $r ??= new Rascunho(['business_id' => $businessId, 'user_id' => (int) $autor->id, 'contact_id' => $contactId]);
            $r->evolucao = $evolucao;
            $r->nota_privada = $nota;
            $r->save();

            return self::versaoDe($r);
        });
    }

    /** @return array{evolucao: string, nota_privada: string, salvo_em: string, versao: string}|null */
    public function doAutor(User $autor, int $businessId, int $contactId): ?array
    {
        $r = Rascunho::query()->where('business_id', $businessId)->where('user_id', (int) $autor->id)->where('contact_id', $contactId)->first();

        return $r === null ? null : [
            'evolucao' => (string) $r->evolucao,
            'nota_privada' => (string) $r->nota_privada,
            'salvo_em' => $r->updated_at?->format('Y-m-d H:i') ?? '',
            'versao' => self::versaoDe($r),
        ];
    }

    public function apagar(User $autor, int $businessId, int $contactId): void
    {
        Rascunho::query()->where('business_id', $businessId)->where('user_id', (int) $autor->id)->where('contact_id', $contactId)->delete();
    }

    /**
     * "Ficou pela metade" do Hoje: os rascunhos DESTE autor, com o nome do paciente. Sem o texto.
     *
     * @return list<array{contact_id: int, paciente: string, salvo_em: string}>
     */
    public function pendentesDoAutor(User $autor, int $businessId): array
    {
        return DB::table('clinica_rascunhos as r')->join('contacts as p', 'p.id', '=', 'r.contact_id')
            ->where('r.business_id', $businessId)->where('p.business_id', $businessId)->where('r.user_id', (int) $autor->id)
            ->orderByDesc('r.updated_at')->limit(10)->get(['r.contact_id', 'p.name', 'r.updated_at'])
            ->map(fn ($x) => ['contact_id' => (int) $x->contact_id, 'paciente' => (string) $x->name, 'salvo_em' => substr((string) $x->updated_at, 0, 16)])
            ->values()->all();
    }
}
