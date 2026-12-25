<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\RegistroDeAcesso;

/** Processo, partes, conflito de interesse, abertura do caso geral e importação de carteira. */
final class ProcessosDoCaso
{
    public const TIPOS = ['principal' => 'Principal', 'recurso' => 'Recurso', 'incidente' => 'Incidente', 'execucao' => 'Cumprimento ou execução'];

    public function __construct(private readonly RegistroDeAcesso $registro) {}

    public static function chave(string $nome): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($nome)))), 0, 191);
    }

    public static function hashDoDocumento(?string $doc): ?string
    {
        $d = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $doc));

        return strlen($d) >= 11 ? hash_hmac('sha256', $d, (string) config('app.key')) : null;
    }

    /**
     * Mesma pessoa dos dois lados. Procura a parte contrária nova entre os clientes (com ou sem caso aberto, e
     * quem pediu atendimento) e as partes, e o cliente novo entre as partes contrárias. Diz onde está o
     * conflito, sem mostrar o caso.
     *
     * @return list<array{nome: string, onde: string}>
     */
    public function conflitos(int $businessId, string $cliente, ?string $docCliente, string $contraria = '', ?string $docContraria = null, ?int $foraDoCaso = null): array
    {
        $out = [];
        $partes = fn (string $nome, ?string $hash, string $lado) => DB::table('jr_partes')->where('business_id', $businessId)->where('lado', $lado)->when($foraDoCaso, fn ($q) => $q->where('caso_id', '!=', $foraDoCaso))
            ->where(fn ($q) => $q->where('nome_chave', self::chave($nome))->when($hash !== null, fn ($w) => $w->orWhere('documento_hash', $hash)))->exists();
        if (trim($cliente) !== '' && $partes($cliente, self::hashDoDocumento($docCliente), 'contraria')) {
            $out[] = ['nome' => $cliente, 'onde' => 'é parte contrária em outro caso do escritório'];
        }
        if (trim($contraria) !== '') {
            $onde = $partes($contraria, self::hashDoDocumento($docContraria), 'cliente') ? 'é cliente do escritório' : $this->comoCliente($businessId, $contraria, $docContraria, $foraDoCaso);
            if ($onde !== null) {
                $out[] = ['nome' => $contraria, 'onde' => $onde];
            }
        }

        return $out;
    }

    /** @param  list<array{nome: string, onde: string}>  $l */
    public static function emFrase(array $l): string
    {
        return implode('; ', array_map(fn (array $c) => $c['nome'].' '.$c['onde'], $l));
    }

    /** Esta pessoa já é cliente, já foi aceita ou pediu atendimento? O sigilo começa no primeiro contato, não no caso aberto. */
    private function comoCliente(int $businessId, string $nome, ?string $doc, ?int $foraDoCaso): ?string
    {
        $chave = self::chave($nome);
        $doc = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $doc));
        $doc = strlen($doc) >= 11 ? $doc : null;
        // O banco acha quem tem a primeira palavra do nome ou o documento; o nome inteiro é comparado aqui, sem acento nem espaço a mais.
        $ids = DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('type', ['customer', 'both'])
            ->where(fn ($q) => $q->where('name', 'like', '%'.addcslashes(Str::before(trim($nome), ' '), '%_\\').'%')
                ->when($doc !== null, fn ($w) => $w->orWhereRaw("UPPER(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(cpf_cnpj, ''), tax_number, ''), '.', ''), '-', ''), '/', '')) = ?", [$doc])))
            ->get(['id', 'name', 'cpf_cnpj', 'tax_number'])
            ->filter(fn ($c) => self::chave((string) $c->name) === $chave || ($doc !== null && strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($c->cpf_cnpj ?: $c->tax_number))) === $doc))
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
        if ($foraDoCaso !== null) {
            // O cliente deste mesmo caso não é achado como se fosse de outro.
            $ids = array_values(array_diff($ids, [(int) DB::table('jr_casos')->where('business_id', $businessId)->where('id', $foraDoCaso)->value('contact_id')]));
        }
        if ($ids !== []) {
            return DB::table('jr_casos')->where('business_id', $businessId)->whereIn('contact_id', $ids)->exists() ? 'é cliente do escritório' : 'está no cadastro de clientes, ainda sem caso';
        }
        foreach (DB::table('jr_cadastros')->where('business_id', $businessId)->where('situacao', 'novo')->orderByDesc('id')->limit(500)->pluck('dados') as $x) {
            try {
                $d = (array) json_decode(Crypt::decryptString((string) $x), true);
            } catch (DecryptException $e) {
                // Um pré-cadastro que não abre não derruba a conferência dos outros.
                report($e);

                continue;
            }
            if (self::chave((string) ($d['nome'] ?? '')) === $chave || ($doc !== null && strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($d['documento'] ?? ''))) === $doc)) {
                return 'pediu atendimento e espera resposta em Pré-cadastros';
            }
        }

        return null;
    }

    /**
     * Abre um caso de qualquer área. Com conflito, só depois de a pessoa dizer que conferiu.
     *
     * @param  array{contact_id: int, titulo: string, area: string, numero?: ?string, vara?: ?string, contraria?: ?string, documento_contraria?: ?string, valor_causa?: ?float, unidade_id?: ?int}  $d
     */
    public function abrir(int $businessId, Authenticatable $quem, Advogado $adv, array $d, bool $ciente): Caso
    {
        $cli = DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $d['contact_id'])->first(['id', 'name', 'cpf_cnpj', 'tax_number']) ?? throw new DomainException('Escolha o cliente.');
        if (! array_key_exists($d['area'], (array) config('juridico.areas'))) {
            throw new DomainException('Escolha a área.');
        }
        $doc = $cli->cpf_cnpj ?: $cli->tax_number;
        $conf = $this->conflitos($businessId, (string) $cli->name, $doc, (string) ($d['contraria'] ?? ''), $d['documento_contraria'] ?? null);
        if ($conf !== [] && ! $ciente) {
            throw new DomainException('Possível conflito de interesse: '.self::emFrase($conf).'. Confira antes e marque que conferiu.');
        }

        return DB::transaction(function () use ($businessId, $quem, $adv, $d, $cli, $doc, $conf) {
            $c = Caso::query()->create(['business_id' => $businessId, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $adv->id, 'contact_id' => (int) $cli->id, 'tipo' => 'outro', 'situacao' => 'novo']);
            $c->forceFill(['titulo' => mb_substr(trim($d['titulo']), 0, 191), 'area' => $d['area'], 'etapa' => array_key_first((array) config('juridico.etapas')), 'etapa_em' => now(), 'valor_causa' => $d['valor_causa'] ?? null, 'unidade_id' => $d['unidade_id'] ?? null])->save();
            $this->parte($c, 'cliente', (string) $cli->name, $doc, (int) $cli->id);
            if (trim((string) ($d['contraria'] ?? '')) !== '') {
                $this->parte($c, 'contraria', (string) $d['contraria'], $d['documento_contraria'] ?? null);
            }
            if (trim((string) ($d['numero'] ?? '')) !== '') {
                $this->processo($c, (string) $d['numero'], 'principal', $d['vara'] ?? null);
            }
            $this->registro->doCaso($c, $quem, 'caso_aberto', ['area' => $d['area'], 'conflito_conferido' => $conf !== []]);

            return $c;
        });
    }

    public function parte(Caso $c, string $lado, string $nome, ?string $doc = null, ?int $contato = null): int
    {
        if (! in_array($lado, ['cliente', 'contraria', 'terceiro'], true) || mb_strlen(trim($nome)) < 2) {
            throw new DomainException('Informe o nome e de que lado a pessoa está.');
        }
        $h = self::hashDoDocumento($doc);
        $ja = DB::table('jr_partes')->where('caso_id', $c->id)->where(fn ($q) => $q->where('nome_chave', self::chave($nome))->when($h !== null, fn ($w) => $w->orWhere('documento_hash', $h)))->first(['id', 'lado']);
        if ($ja !== null) {
            throw new DomainException($ja->lado === $lado ? 'Esta pessoa já está no caso.' : 'Esta pessoa já está do outro lado deste caso.');
        }

        return (int) DB::table('jr_partes')->insertGetId(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'lado' => $lado, 'nome' => mb_substr(trim($nome), 0, 191), 'nome_chave' => self::chave($nome), 'documento_hash' => $h,
            'documento' => $h !== null ? Crypt::encryptString((string) $doc) : null, 'contact_id' => $contato, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function processo(Caso $c, string $numero, string $tipo = 'principal', ?string $vara = null, ?string $classe = null): int
    {
        $n = NumeroCnj::limpar($numero);
        $biz = (int) $c->business_id;
        if (! isset(self::TIPOS[$tipo])) {
            throw new DomainException('Escolha o tipo do processo.');
        }
        $principal = DB::table('jr_processos')->where('caso_id', $c->id)->where('tipo', 'principal')->value('id');
        if ($tipo === 'principal' && $principal !== null) {
            throw new DomainException('Este caso já tem o processo principal. Cadastre como recurso, incidente ou execução.');
        }
        if ($tipo !== 'principal' && $principal === null) {
            throw new DomainException('Cadastre antes o processo principal.');
        }
        if (DB::table('jr_processos')->where('business_id', $biz)->where('numero', $n)->exists()) {
            throw new DomainException('Este processo já está cadastrado no escritório.');
        }

        return (int) DB::table('jr_processos')->insertGetId(['business_id' => $biz, 'caso_id' => $c->id, 'numero' => $n, 'tipo' => $tipo, 'principal_id' => $tipo === 'principal' ? null : $principal, 'tribunal' => NumeroCnj::tribunal($n), 'vara' => $vara, 'classe' => $classe, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Carteira em planilha: cliente;documento;numero;titulo;area;contraria;valor;risco. Primeiro a prévia.
     *
     * @return array{novos: int, repetidos: int, clientes: int, erros: list<string>}
     */
    public function importar(int $businessId, Authenticatable $quem, Advogado $adv, string $csv, bool $gravar): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        mb_check_encoding($csv, 'UTF-8') || $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        $l = array_values(array_filter(preg_split('/\R/', $csv) ?: [], fn ($x) => trim($x) !== ''));
        $cab = array_map(fn ($x) => self::chave($x), str_getcsv(array_shift($l) ?? '', ';', '"', ''));
        if (array_diff(['cliente', 'numero'], $cab) !== []) {
            throw new DomainException('A planilha precisa das colunas cliente e numero, separadas por ponto e vírgula.');
        }
        if (count($l) > 5000) {
            throw new DomainException('Até 5.000 processos por arquivo.');
        }
        $r = ['novos' => 0, 'repetidos' => 0, 'clientes' => 0, 'erros' => []];
        $numeros = array_flip(DB::table('jr_processos')->where('business_id', $businessId)->pluck('numero')->all());
        $porDoc = [];
        $porNome = [];
        foreach (DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->get(['id', 'name', 'cpf_cnpj', 'tax_number']) as $c) {
            $d = (string) preg_replace('/\D/', '', (string) ($c->cpf_cnpj ?: $c->tax_number));
            strlen($d) >= 11 && $porDoc[$d] = (int) $c->id;
            $porNome[self::chave((string) $c->name)] ??= (int) $c->id;
        }
        $areas = (array) config('juridico.areas');
        $fazer = function () use ($l, $cab, &$r, &$numeros, &$porDoc, &$porNome, $areas, $businessId, $quem, $adv, $gravar) {
            $etapa = array_key_first((array) config('juridico.etapas'));
            foreach ($l as $i => $linha) {
                $x = array_combine($cab, array_pad(array_slice(array_map('trim', str_getcsv($linha, ';', '"', '')), 0, count($cab)), count($cab), ''));
                try {
                    $n = NumeroCnj::limpar($x['numero']);
                    if (mb_strlen($x['cliente']) < 2) {
                        throw new DomainException('sem cliente');
                    }
                    $valor = $this->valor($x['valor'] ?? '');
                } catch (DomainException $e) {
                    $r['erros'][] = 'Linha '.($i + 2).': '.$e->getMessage();

                    continue;
                }
                if (isset($numeros[$n])) {
                    $r['repetidos']++;

                    continue;
                }
                $numeros[$n] = true;
                $doc = (string) preg_replace('/\D/', '', $x['documento'] ?? '');
                $id = (strlen($doc) >= 11 ? ($porDoc[$doc] ?? null) : null) ?? (strlen($doc) >= 11 ? null : ($porNome[self::chave($x['cliente'])] ?? null));
                if ($id === null) {
                    $r['clientes']++;
                    $id = ! $gravar ? -$r['clientes'] : (int) DB::table('contacts')->insertGetId(['business_id' => $businessId, 'type' => 'customer', 'name' => $x['cliente'], 'mobile' => '', 'cpf_cnpj' => $doc ?: null, 'tax_number' => $doc ?: null, 'contact_status' => 'active', 'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now(), 'updated_at' => now()]);
                    strlen($doc) >= 11 && $porDoc[$doc] = $id;
                    $porNome[self::chave($x['cliente'])] = $id;
                }
                $r['novos']++;
                if (! $gravar) {
                    continue;
                }
                $c = Caso::query()->create(['business_id' => $businessId, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $adv->id, 'contact_id' => $id, 'tipo' => 'outro', 'situacao' => 'em_andamento']);
                $area = Str::slug($x['area'] ?? '', '_');
                $risco = Str::ascii(mb_strtolower($x['risco'] ?? ''));
                $c->forceFill(['titulo' => mb_substr($x['titulo'] ?? '', 0, 191) ?: NumeroCnj::formatar($n), 'area' => isset($areas[$area]) ? $area : 'outra', 'etapa' => $etapa, 'etapa_em' => now(), 'valor_causa' => $valor, 'risco' => in_array($risco, ['provavel', 'possivel', 'remoto'], true) ? $risco : null, 'valor_risco' => $risco !== '' ? $valor : null])->saveQuietly();
                DB::table('jr_processos')->insert(['business_id' => $businessId, 'caso_id' => $c->id, 'numero' => $n, 'tipo' => 'principal', 'tribunal' => NumeroCnj::tribunal($n), 'created_at' => now(), 'updated_at' => now()]);
                $this->parte($c, 'cliente', $x['cliente'], $doc ?: null, $id);
                if (($x['contraria'] ?? '') !== '' && self::chave($x['contraria']) !== self::chave($x['cliente'])) {
                    $this->parte($c, 'contraria', $x['contraria']);
                }
            }
        };
        $gravar ? DB::transaction($fazer) : $fazer();

        return $r;
    }

    private function valor(string $v): ?float
    {
        if ($v === '') {
            return null;
        }
        $n = preg_match('/,\d{1,2}$/', $v) === 1 ? str_replace(['.', ','], ['', '.'], $v) : $v;

        return is_numeric($n) && (float) $n >= 0 ? round((float) $n, 2) : throw new DomainException('valor "'.$v.'" não é número');
    }
}
