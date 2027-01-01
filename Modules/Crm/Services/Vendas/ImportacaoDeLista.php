<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use App\Contact;
use App\Support\BR\Uf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Entities\Deal;
use Modules\Crm\Services\ContatoRepetido;

/**
 * Lista de contatos ou de contas em aberto vinda de planilha (US-CRM-103): diz o que entrou, o que ficou de
 * fora e por quê, roda em pedaços sem travar o sistema, não repete ao importar de novo e pode ser desfeita.
 */
final class ImportacaoDeLista
{
    public const PEDACO = 200;

    public const COLUNAS = [
        'contatos' => ['nome', 'empresa', 'telefone', 'email', 'cnpj', 'cidade', 'estado', 'ramo', 'porte'],
        'titulos' => ['numero', 'tipo', 'cnpj', 'nome', 'emissao', 'vencimento', 'valor'],
    ];

    public function __construct(private readonly ContatoRepetido $repetido, private readonly ContatoNovo $novo) {}

    /** Lê a planilha e deixa o lote na fila. Coluna que falta é dita antes de gravar qualquer coisa. */
    public function receber(int $businessId, string $tipo, string $origem, string $csv, int $userId): int
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $linhas = array_values(array_filter(preg_split('/\r\n|\r|\n/', $csv) ?: [], fn ($l) => trim($l, " \t;,") !== ''));
        if (! isset(self::COLUNAS[$tipo]) || count($linhas) < 2) {
            throw new \DomainException('A planilha está vazia.');
        }
        if (count($linhas) > 50001) {
            throw new \DomainException('Divida a planilha: o limite é 50 mil linhas.');
        }
        $sep = substr_count($linhas[0], ';') >= substr_count($linhas[0], ',') ? ';' : ',';
        $cab = array_map(fn ($c) => trim(\Illuminate\Support\Str::slug((string) $c, '_')), str_getcsv($linhas[0], $sep, '"', ''));
        $precisa = $tipo === 'contatos' ? ['nome'] : ['numero', 'tipo', 'vencimento', 'valor'];
        if ($faltam = array_diff($precisa, $cab)) {
            throw new \DomainException('Faltam colunas: '.implode(', ', $faltam).'. O cabeçalho certo é: '.implode('; ', self::COLUNAS[$tipo]).'.');
        }
        $dados = [];
        foreach (array_slice($linhas, 1) as $n => $l) {
            $v = str_getcsv($l, $sep, '"', '');
            $d = ['_l' => $n + 2];
            foreach ($cab as $i => $c) {
                if (in_array($c, self::COLUNAS[$tipo], true)) {
                    $d[$c] = trim((string) ($v[$i] ?? ''));
                }
            }
            $dados[] = $d;
        }

        return (int) DB::table('crm_lotes_importacao')->insertGetId(['business_id' => $businessId, 'tipo' => $tipo, 'origem' => mb_substr(trim($origem), 0, 80) ?: 'Planilha', 'situacao' => 'fila', 'linhas' => count($dados),
            'conteudo' => json_encode($dados, JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return bool verdadeiro enquanto ainda há linha para ler */
    public function pedaco(int $businessId, int $loteId): bool
    {
        return DB::transaction(function () use ($businessId, $loteId) {
            // Uma lista por vez na empresa: a mesma planilha em dois lotes não cadastra a pessoa duas vezes.
            DB::table('crm_lotes_importacao')->where('business_id', $businessId)->orderBy('id')->lockForUpdate()->pluck('id');
            $lote = DB::table('crm_lotes_importacao')->where('business_id', $businessId)->where('id', $loteId)->lockForUpdate()->first();
            if ($lote === null || ! in_array($lote->situacao, ['fila', 'rodando'], true)) {
                return false;
            }
            $resta = (array) json_decode((string) $lote->conteudo, true);
            $agora = array_splice($resta, 0, self::PEDACO);
            $pulados = json_decode((string) $lote->pulados, true) ?: [];
            $ids = json_decode((string) $lote->ids, true) ?: [];
            foreach ($agora as $d) {
                $r = $lote->tipo === 'contatos' ? $this->contato($businessId, $lote, $d) : $this->titulo($businessId, $lote, $d);
                if (is_string($r)) {
                    $pulados[] = ['linha' => $d['_l'], 'motivo' => $r];
                } else {
                    $ids[] = $r;
                }
            }
            DB::table('crm_lotes_importacao')->where('id', $loteId)->update(['situacao' => $resta === [] ? 'pronta' : 'rodando', 'lidas' => (int) $lote->lidas + count($agora), 'entraram' => count($ids), 'pulados' => json_encode($pulados, JSON_UNESCAPED_UNICODE),
                'ids' => json_encode($ids), 'conteudo' => $resta === [] ? null : json_encode($resta, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

            return $resta !== [];
        });
    }

    /**
     * Desfaz o lote. O que já foi usado (venda, título pago, negócio mexido) fica, e a resposta diz quantos ficaram.
     *
     * @return array{tirados: int, ficaram: int}
     */
    public function desfazer(int $businessId, int $loteId, int $userId): array
    {
        return DB::transaction(function () use ($businessId, $loteId) {
            $lote = DB::table('crm_lotes_importacao')->where('business_id', $businessId)->where('id', $loteId)->lockForUpdate()->first();
            abort_if($lote === null, 404);
            if ($lote->situacao !== 'pronta') {
                throw new \DomainException($lote->situacao === 'desfeita' ? 'Esta importação já foi desfeita.' : 'Espere a importação terminar.');
            }
            $tirados = 0;
            $ficam = [];
            foreach (json_decode((string) $lote->ids, true) ?: [] as $x) {
                $saiu = $lote->tipo === 'contatos' ? $this->tirarContato($businessId, $x) : $this->tirarTitulo($businessId, (int) $x['id']);
                $saiu ? $tirados++ : $ficam[] = $x;
            }
            DB::table('crm_lotes_importacao')->where('id', $loteId)->update(['situacao' => 'desfeita', 'ids' => json_encode($ficam), 'updated_at' => now()]);

            return ['tirados' => $tirados, 'ficaram' => count($ficam)];
        });
    }

    /** @return list<array<string, mixed>> */
    public function lotes(int $businessId): array
    {
        return DB::table('crm_lotes_importacao as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')->where('l.business_id', $businessId)->orderByDesc('l.id')->limit(30)->get(['l.id', 'l.tipo', 'l.origem', 'l.situacao', 'l.linhas', 'l.lidas', 'l.entraram', 'l.pulados', 'l.created_at', 'u.first_name'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'tipo' => $l->tipo, 'origem' => $l->origem, 'situacao' => $l->situacao, 'linhas' => (int) $l->linhas, 'lidas' => (int) $l->lidas, 'entraram' => (int) $l->entraram, 'pulados' => array_slice($p = json_decode((string) $l->pulados, true) ?: [], 0, 200),
                'quantos_pulados' => count($p), 'quando' => Carbon::parse($l->created_at)->format('d/m/Y H:i'), 'quem' => $l->first_name])->all();
    }

    /** @return array{contato: int, negocio: int}|string */
    private function contato(int $businessId, object $lote, array $d): array|string
    {
        $nome = (string) ($d['nome'] ?? '');
        $fone = ContatoRepetido::telefone($d['telefone'] ?? '');
        $email = mb_strtolower((string) ($d['email'] ?? ''));
        if ($nome === '') {
            return 'Sem nome';
        }
        if ($fone === '' && $email === '') {
            return 'Sem telefone e sem e-mail';
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'E-mail inválido';
        }
        if ($this->repetido->achar($businessId, $fone, $email, $d['cnpj'] ?? '') !== null) {
            return 'Já está no cadastro';
        }
        $estado = Uf::doCadastro((string) ($d['estado'] ?? ''));
        if ($estado === null) {
            return 'Estado não reconhecido: use a sigla, como SC';
        }
        $c = new Contact;
        $c->forceFill(['business_id' => $businessId, 'type' => 'customer', 'name' => mb_substr($nome, 0, 191), 'supplier_business_name' => ($d['empresa'] ?? '') ?: null, 'mobile' => $fone !== '' ? $fone : '0', 'email' => $email ?: null, 'tax_number' => ($d['cnpj'] ?? '') ?: null,
            'city' => ($d['cidade'] ?? '') ?: null, 'state' => $estado ?: null, 'contact_id' => 'IMP'.$lote->id.'-'.$d['_l'], 'created_by' => (int) $lote->user_id])->save();
        $q = array_filter(['ramo' => \Illuminate\Support\Str::slug((string) ($d['ramo'] ?? ''), '_'), 'porte' => \Illuminate\Support\Str::slug((string) ($d['porte'] ?? ''), '_')]);
        // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
        $n = Deal::query()->withoutGlobalScopes()->create(['business_id' => $businessId, 'contact_id' => $c->id, 'titulo' => mb_substr(($d['empresa'] ?? '') ?: $nome, 0, 191), 'stage' => Deal::STAGE_LEAD, 'origem' => 'planilha', 'utm_campaign' => $lote->origem,
            'valor_estimado' => 0, 'owner_user_id' => (int) $lote->user_id, 'qualificacao' => $q ?: null]);
        $this->novo->nasceu($businessId, (int) $n->id, true);

        return ['contato' => (int) $c->id, 'negocio' => (int) $n->id];
    }

    /** Conta em aberto do sistema antigo. Só entra em aberto: nada é baixado, cobrado nem avisado. @return array{id: int}|string */
    private function titulo(int $businessId, object $lote, array $d): array|string
    {
        $tipo = ['receber' => 'receber', 'r' => 'receber', 'pagar' => 'pagar', 'p' => 'pagar'][mb_strtolower((string) ($d['tipo'] ?? ''))] ?? null;
        $valor = self::valor((string) ($d['valor'] ?? ''));
        $vence = self::data((string) ($d['vencimento'] ?? ''));
        $emissao = self::data((string) ($d['emissao'] ?? '')) ?? $vence;
        if ($tipo === null) {
            return 'O tipo é receber ou pagar';
        }
        if ($valor === null || (float) $valor <= 0) {
            return 'Valor inválido';
        }
        if ($vence === null) {
            return 'Vencimento inválido';
        }
        if (($d['numero'] ?? '') === '') {
            return 'Sem número';
        }
        $c = $this->repetido->achar($businessId, null, null, $d['cnpj'] ?? '', ['customer', 'supplier', 'both']);
        if ($c === null && ($d['nome'] ?? '') === '') {
            return 'Sem cliente ou fornecedor';
        }
        $chave = 'carga:'.sha1(implode('|', [$tipo, $d['numero'], $c?->id ?? mb_strtolower((string) $d['nome']), $vence, $valor]));
        if (DB::table('fin_titulos')->where('business_id', $businessId)->where('origem_chave', $chave)->exists()) {
            return 'Já foi importado';
        }
        $t = app(\Modules\Financeiro\Services\LancamentoDeTitulo::class)->criar(['business_id' => $businessId, 'numero' => mb_substr((string) $d['numero'], 0, 20), 'tipo' => $tipo, 'cliente_id' => $c?->id, 'cliente_descricao' => mb_substr((string) (($d['nome'] ?? '') ?: $c?->name), 0, 255),
            'valor_total' => $valor, 'emissao' => $emissao, 'vencimento' => $vence, 'competencia_mes' => substr((string) $emissao, 0, 7), 'origem_chave' => $chave, 'metadata' => ['lote_importacao' => (int) $lote->id], 'created_by' => (int) $lote->user_id]);

        return ['id' => (int) $t->id];
    }

    private function tirarContato(int $businessId, array $x): bool
    {
        $mexido = DB::table('transactions')->where('business_id', $businessId)->where('contact_id', $x['contato'])->exists()
            || DB::table('crm_ofertas')->where('business_id', $businessId)->where('deal_id', $x['negocio'])->exists()
            || DB::table('crm_deals')->where('business_id', $businessId)->where('contact_id', $x['contato'])->where('id', '!=', $x['negocio'])->exists()
            || DB::table('crm_deals')->where('id', $x['negocio'])->where(fn ($q) => $q->where('stage', '!=', 'lead')->orWhere('versao', '>', 0)->orWhereNotNull('primeiro_retorno_em'))->exists()
            || DB::table('fin_titulos')->where('business_id', $businessId)->where('cliente_id', $x['contato'])->exists();
        if ($mexido) {
            return false;
        }
        DB::table('crm_deals')->where('business_id', $businessId)->where('id', $x['negocio'])->update(['deleted_at' => now()]);
        DB::table('contacts')->where('business_id', $businessId)->where('id', $x['contato'])->update(['deleted_at' => now()]);

        return true;
    }

    private function tirarTitulo(int $businessId, int $id): bool
    {
        // Título não se apaga: cancela, e só se ninguém mexeu nele.
        return DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $id)->where('status', 'aberto')->whereColumn('valor_aberto', 'valor_total')->update(['status' => 'cancelado', 'origem_chave' => null, 'updated_at' => now()]) > 0;
    }

    /** "1.234,56", "1,234.56", "1234.56", com ou sem o cifrão: devolve com ponto e 2 casas; nulo quando não é número ou quando dá para ler de dois jeitos ("1,234"). */
    public static function valor(string $v): ?string
    {
        $v = preg_replace('/R\$|BRL|[\s\x{00A0}\x{202F}]/iu', '', $v) ?? '';
        if (preg_match('/[^\d.,-]/', $v)) { // "1e3", "12x": não é um valor que dê para adivinhar
            return null;
        }
        $virgula = strrpos($v, ',');
        $ponto = strrpos($v, '.');
        if ($virgula !== false && $ponto !== false) { // o último separador é o dos centavos
            [$mil, $centavos] = $virgula > $ponto ? ['.', ','] : [',', '.'];
            if (substr_count($v, $centavos) > 1 || ! preg_match('/^-?\d{1,3}('.preg_quote($mil, '/').'\d{3})+'.preg_quote($centavos, '/').'\d+$/', $v)) {
                return null;
            }
            $v = str_replace($centavos, '.', str_replace($mil, '', $v));
        } elseif ($virgula !== false) {
            if (substr_count($v, ',') > 1 || preg_match('/^-?[1-9]\d{0,2},\d{3}$/', $v)) {
                return null;
            }
            $v = str_replace(',', '.', $v);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace('.', '', $v);
        }

        return is_numeric($v) ? number_format((float) $v, 2, '.', '') : null;
    }

    public static function data(string $v): ?string
    {
        foreach (['d/m/Y', 'Y-m-d', 'd/m/y'] as $f) {
            $d = \DateTimeImmutable::createFromFormat('!'.$f, trim($v));
            if ($d !== false && $d->format($f) === trim($v)) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }
}
