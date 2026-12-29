<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Business;
use App\Contact;
use App\Contracts\Acesso\PlanoDaEmpresa;
use App\Contracts\Privacidade\ApagaPessoasDaEmpresa;
use App\Services\Loja\DadosDoCliente;
use App\Services\Loja\LojaException;
use App\Services\Loja\PessoasNosModulos;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quanto tempo os dados ficam depois que o contrato acaba, e a exclusão dos dados pessoais depois disso (UC-SAASS-25).
 * O prazo é da plataforma (`guarda_apos_contrato_dias`, zero = não há prazo). Nada se apaga sozinho: alguém da plataforma
 * marca a empresa pelo nome, há uma semana para desistir, e só então a rotina do dia apaga. Venda, nota, valor e histórico
 * fiscal ficam, sem o nome das pessoas, porque a guarda deles é obrigatória.
 */
final class GuardaDosDados
{
    public const DIAS_PARA_DESISTIR = 7;

    public const MINIMO_DIAS = 90;

    /** Pedido de renovação mais velho que isto, sem pagamento, não segura mais a exclusão. */
    private const DIAS_ESPERANDO_PAGAMENTO = 30;

    public function __construct(private readonly RegrasDaPlataforma $regras, private readonly PlanoDaEmpresa $plano) {}

    public function dias(): int
    {
        return (int) $this->regras->valor('guarda_apos_contrato_dias');
    }

    /** @return array{fim: string, ate: string, apagado_em: ?string, apagar_em: ?string}|null nulo com contrato valendo, sem prazo definido ou sem contrato nenhum */
    public function situacao(int $businessId): ?array
    {
        $dias = $this->dias();
        if ($dias < 1 || $this->plano->temPlano($businessId) || ($fim = $this->fimDoContrato($businessId)) === null) {
            return null;
        }
        $registro = DB::table('acesso_encerramentos')->where('business_id', $businessId)->first(['apagado_em', 'apagar_em']);
        if ($registro?->apagado_em !== null && $fim->gt(CarbonImmutable::parse($registro->apagado_em))) {
            $registro = null; // voltou depois da exclusão, e o contrato novo também acabou
        }

        return ['fim' => $fim->toDateString(), 'ate' => $fim->addDays($dias)->toDateString(),
            'apagado_em' => $registro?->apagado_em, 'apagar_em' => $registro?->apagado_em === null ? $registro?->apagar_em : null];
    }

    /** SUPERADMIN: todas as empresas sem contrato, só para a plataforma. @return list<array<string, mixed>> */
    public function daPlataforma(): array
    {
        if ($this->dias() < 1) {
            return [];
        }
        $lista = [];
        foreach (DB::table('business')->whereIn('id', DB::table('subscriptions')->select('business_id'))->orderBy('name')->get(['id', 'name']) as $b) {
            if (($s = $this->situacao((int) $b->id)) !== null) {
                $lista[] = ['id' => (int) $b->id, 'empresa' => (string) $b->name, 'venceu' => $s['ate'] < today()->toDateString()] + $s;
            }
        }

        return collect($lista)->sortBy('ate')->values()->all();
    }

    /** @return string|null o motivo, quando não dá para marcar */
    public function marcar(int $businessId, string $nomeDigitado, User $quem): ?string
    {
        return DB::transaction(function () use ($businessId, $nomeDigitado, $quem): ?string {
            $empresa = Business::query()->lockForUpdate()->findOrFail($businessId);
            if ($motivo = $this->impede($businessId, $quem)) {
                return $motivo;
            }
            if (trim(mb_strtolower($nomeDigitado)) !== trim(mb_strtolower((string) $empresa->name))) {
                return 'O nome digitado não é o desta empresa.';
            }
            $s = $this->situacao($businessId);
            DB::table('acesso_encerramentos')->updateOrInsert(['business_id' => $businessId], ['contrato_fim' => $s['fim'] ?? today()->toDateString(), 'marcado_por' => $quem->id, 'apagado_em' => null,
                'apagar_em' => now()->addDays(self::DIAS_PARA_DESISTIR), 'updated_at' => now(), 'created_at' => now()]);
            app(RegistroDeAcesso::class)->aconteceu($empresa, 'exclusao_marcada', $businessId, ['apagar_em' => now()->addDays(self::DIAS_PARA_DESISTIR)->toDateString()]);

            return null;
        });
    }

    public function desmarcar(int $businessId): bool
    {
        $n = DB::table('acesso_encerramentos')->where('business_id', $businessId)->whereNull('apagado_em')->whereNotNull('apagar_em')->update(['apagar_em' => null, 'updated_at' => now()]);
        $n > 0 && app(RegistroDeAcesso::class)->aconteceu(Business::query()->findOrFail($businessId), 'exclusao_desmarcada', $businessId);

        return $n > 0;
    }

    /** SUPERADMIN: rotina do dia. Confere tudo de novo antes: quem voltou a pagar na semana não perde nada. @return array<int, string> empresa => o que houve */
    public function apagarVencidas(bool $simular = false): array
    {
        $feito = [];
        foreach (DB::table('acesso_encerramentos')->whereNull('apagado_em')->whereNotNull('apagar_em')->where('apagar_em', '<=', now())->pluck('business_id') as $biz) {
            $biz = (int) $biz;
            if ($motivo = $this->impede($biz)) {
                $simular || $this->desmarcar($biz);
                $feito[$biz] = 'não apagada: '.$motivo;

                continue;
            }
            $feito[$biz] = $simular ? 'seria apagada' : 'apagada: '.json_encode($this->apagar($biz), JSON_UNESCAPED_UNICODE);
        }

        return $feito;
    }

    private function impede(int $businessId, ?User $quem = null): ?string
    {
        $s = $this->situacao($businessId);

        return match (true) {
            $quem !== null && (int) $quem->business_id === $businessId => 'Esta é a empresa de quem está pedindo.',
            $s === null => 'A empresa tem contrato valendo, ou não há prazo de guarda definido.',
            $s['apagado_em'] !== null => 'Os dados desta empresa já foram apagados.',
            $this->esperaPagamento($businessId) => 'Há um pedido de renovação esperando a confirmação do pagamento.',
            $s['ate'] >= today()->toDateString() => 'O prazo de guarda vai até '.CarbonImmutable::parse($s['ate'])->format('d/m/Y').'.',
            default => null,
        };
    }

    private function esperaPagamento(int $businessId): bool
    {
        return DB::table('subscriptions')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', 'waiting')
            ->where('created_at', '>=', now()->subDays(self::DIAS_ESPERANDO_PAGAMENTO))->exists();
    }

    /** Pode parar no meio e continuar no dia seguinte: cada pessoa é apagada por inteiro, e a já apagada não volta para a fila. @return array<string, int> */
    private function apagar(int $biz): array
    {
        $por = (int) DB::table('acesso_encerramentos')->where('business_id', $biz)->value('marcado_por');
        $resumo = ['cadastros' => 0, 'pulados' => 0, 'usuarios' => 0];
        $dados = app(DadosDoCliente::class);
        // SUPERADMIN: rotina da plataforma, sem sessão; a empresa é a do where.
        Contact::query()->withoutGlobalScopes()->where('business_id', $biz)->where('is_default', 0)
            // Quem pediu antes e continua apagado fica de fora; quem voltou e se cadastrou de novo na mesma ficha entra.
            ->where(fn ($w) => $w->whereNotIn('id', fn (Builder $q) => $q->select('contact_id')->from('loja_pedidos_de_dados')->where('business_id', $biz)->where('tipo', 'apagar'))
                ->orWhereRaw("name <> CONCAT('Cliente ', id, ' (dados apagados)')")->orWhere('mobile', '!=', '')->orWhereRaw("COALESCE(email, '') <> ''")
                ->orWhereRaw("COALESCE(NULLIF(cpf_cnpj, ''), tax_number, '') REGEXP '[0-9]'"))
            ->chunkById(200, function ($lote) use ($dados, $por, &$resumo): void {
                foreach ($lote as $c) {
                    try {
                        $dados->apagar($c, 'email', $por, contratoEncerrado: true);
                        $resumo['cadastros']++;
                    } catch (LojaException) {
                        $resumo['pulados']++;
                    }
                }
            });
        $colunas = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('users'));
        foreach (DB::table('users')->where('business_id', $biz)->pluck('id') as $id) {
            AcessoDoAplicativo::encerrarDe((int) $id);
            app(Aparelhos::class)->encerrarTudo($biz, (int) $id, $por);
            DB::table('users')->where('id', $id)->update(array_intersect_key(['allow_login' => 0, 'status' => 'inactive', 'surname' => null, 'first_name' => 'Pessoa', 'last_name' => (string) $id, 'username' => "apagado-{$id}",
                'email' => null, 'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(40)), 'remember_token' => null, 'google_id' => null, 'microsoft_id' => null, 'avatar_url' => null, 'updated_at' => now()]
                + array_fill_keys(['contact_no', 'address', 'dob', 'gender', 'marital_status', 'blood_group', 'contact_number', 'alt_number', 'family_number', 'fb_link', 'twitter_link', 'social_media_1', 'social_media_2',
                    'permanent_address', 'current_address', 'guardian_name', 'bank_details', 'id_proof_name', 'id_proof_number', 'essentials_salary', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'service_staff_pin'], null), $colunas));
            DB::table('acesso_contas')->where('user_id', $id)->update(['fator_segredo' => null, 'fator_ligado_em' => null, 'codigos_reserva' => null, 'senhas_antigas' => null]);
            $resumo['usuarios']++;
        }
        // Quem entrou, de onde e com que aparelho; o histórico de cadastro das pessoas; e o que esperava para voltar.
        DB::table('acesso_entradas')->where('business_id', $biz)->delete();
        DB::table('acesso_aparelhos')->where('business_id', $biz)->delete();
        DB::table('acesso_apagados')->where('business_id', $biz)->delete();
        // O que os módulos guardam de gente, com ficha ou sem: marcação, dependente, parte do processo, conversa, anexo.
        $dados->soltosDaEmpresa($biz);
        $resumo['modulos'] = app(PessoasNosModulos::class)->daEmpresa($biz);
        foreach (app()->tagged(ApagaPessoasDaEmpresa::DA_EMPRESA) as $modulo) {
            $resumo['modulos'] += $modulo->apagarDaEmpresa($biz);
        }
        // Do histórico de alterações ficam a data e quem mexeu; venda, compra e nota seguem nas telas delas.
        app(SeloDaAuditoria::class)->apagarConteudo(fn (Builder $q) => $q->where('business_id', $biz));
        DB::table('business')->where('id', $biz)->update(['is_active' => 0]);
        if ($resumo['pulados'] === 0) {
            DB::table('acesso_encerramentos')->where('business_id', $biz)->update(['apagado_em' => now(), 'resumo' => json_encode($resumo), 'updated_at' => now()]);
        }

        return $resumo;
    }

    /** O último dia que a empresa pagou, ou o do teste. */
    private function fimDoContrato(int $businessId): ?CarbonImmutable
    {
        $ultimo = DB::table('subscriptions')->where('business_id', $businessId)->whereNull('deleted_at')->max(DB::raw('GREATEST(COALESCE(end_date, trial_end_date), COALESCE(trial_end_date, end_date))'));

        return $ultimo === null ? null : CarbonImmutable::parse((string) $ultimo)->startOfDay();
    }
}
