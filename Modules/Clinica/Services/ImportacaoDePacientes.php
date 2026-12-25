<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contact;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Traz os pacientes de outro sistema por planilha CSV: nome, celular, nascimento, CPF e e-mail, e o
 * histórico de atendimentos (data, texto, profissional e conselho), uma linha por atendimento. Quem já existe
 * (mesmo CPF, ou mesmo nome e celular) não entra de novo, nem o atendimento igual: repetir o arquivo é seguro.
 * O histórico fica cifrado e só para leitura, separado do que a clínica escreve.
 */
final class ImportacaoDePacientes
{
    private const COLUNAS = [
        'nome' => ['nome', 'paciente', 'nome completo', 'name'], 'celular' => ['celular', 'telefone', 'whatsapp', 'fone', 'mobile'],
        'nascimento' => ['nascimento', 'data de nascimento', 'dt nascimento', 'data nascimento'], 'cpf' => ['cpf', 'documento'], 'email' => ['email', 'e-mail'],
        'data' => ['data do atendimento', 'atendido em', 'data atendimento', 'data da consulta', 'data'], 'texto' => ['evolução', 'evolucao', 'histórico', 'historico', 'anotações', 'anotacoes', 'atendimento'],
        'profissional' => ['profissional', 'atendido por'], 'conselho' => ['conselho', 'registro', 'crefito', 'crm', 'crp', 'crn'],
    ];

    /** @return array{novos: int, repetidos: int, historicos: int, historicos_repetidos: int, erros: list<string>} */
    public function processar(int $businessId, int $autorId, string $conteudo, bool $gravar, ?string $arquivo = null): array
    {
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }
        $conteudo = ltrim($conteudo, "\xEF\xBB\xBF");
        $sep = substr_count($p = strtok($conteudo, "\r\n") ?: '', ';') >= substr_count($p, ',') ? ';' : ',';
        $linhas = self::ler($conteudo, $sep);
        if (count($linhas) < 2) {
            throw new DomainException('O arquivo está vazio. A primeira linha tem os nomes das colunas.');
        }
        if (count($linhas) > 10001) {
            throw new DomainException('Envie até 10 mil linhas por arquivo.');
        }
        $cab = array_map(fn ($c) => mb_strtolower(trim((string) $c)), $linhas[0]);
        $pos = [];
        foreach (self::COLUNAS as $campo => $nomes) {
            foreach ($cab as $i => $c) {
                if (in_array($c, $nomes, true)) {
                    $pos[$campo] ??= $i;
                }
            }
        }
        if (! isset($pos['nome'])) {
            throw new DomainException('Não achei a coluna "nome" na primeira linha.');
        }
        $trabalho = function () use ($businessId, $autorId, $linhas, $pos, $gravar, $arquivo): array {
            $porCpf = [];
            $porNome = [];
            foreach (DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->get(['id', 'name', 'mobile', 'cpf_cnpj', 'tax_number']) as $c) {
                foreach ([$c->cpf_cnpj, $c->tax_number] as $doc) {
                    ($d = self::digitos($doc)) !== '' && $porCpf[$d] ??= (int) $c->id;
                }
                $porNome[self::chave((string) $c->name, $c->mobile)] ??= (int) $c->id;
            }
            $novos = 0;
            $repetidos = 0;
            $historicos = 0;
            $historicos_repetidos = 0;
            $vistos = [];
            $erros = [];
            foreach (array_slice($linhas, 1) as $i => $v) {
                $p = array_map(fn ($c) => trim((string) ($v[$c] ?? '')), $pos) + array_fill_keys(array_keys(self::COLUNAS), '');
                $n = $i + 2;
                $cpf = self::digitos($p['cpf']);
                if (mb_strlen($p['nome']) < 3) {
                    $erros[] = "Linha {$n}: falta o nome.";

                    continue;
                }
                if ($cpf !== '' && ! self::cpfValido($cpf)) {
                    $erros[] = "Linha {$n}: CPF não confere.";

                    continue;
                }
                $nasc = $p['nascimento'] !== '' ? self::data($p['nascimento']) : null;
                if ($p['nascimento'] !== '' && $nasc === null) {
                    $erros[] = "Linha {$n}: data de nascimento não confere.";

                    continue;
                }
                $quando = $p['data'] !== '' ? self::data($p['data']) : null;
                if ($p['texto'] !== '' && $quando === null) {
                    $erros[] = "Linha {$n}: o atendimento está sem data ou a data não confere.";

                    continue;
                }
                $chave = self::chave($p['nome'], $p['celular']);
                $id = ($cpf !== '' ? ($porCpf[$cpf] ?? null) : null) ?? $porNome[$chave] ?? null;
                if ($id !== null) {
                    // Outra linha do mesmo paciente neste arquivo é só mais um atendimento dele.
                    isset($vistos[$chave]) || $repetidos++;
                } else {
                    $novos++;
                    $id = $gravar ? $this->cadastrar($businessId, $autorId, $p, $cpf, $nasc) : -$n;
                    $cpf !== '' && $porCpf[$cpf] = $id;
                    $porNome[$chave] = $id;
                }
                $vistos[$chave] = true;
                if ($p['texto'] === '') {
                    continue;
                }
                $hash = hash_hmac('sha256', $quando.'|'.$p['texto'], (string) config('app.key'));
                if (isset($vistos[$id.$hash]) || ($id > 0 && DB::table('clinica_historicos')->where('business_id', $businessId)->where('contact_id', $id)->where('hash', $hash)->exists())) {
                    $historicos_repetidos++;

                    continue;
                }
                $vistos[$id.$hash] = true;
                $historicos++;
                if ($gravar) {
                    DB::table('clinica_historicos')->insert(['business_id' => $businessId, 'contact_id' => $id, 'data' => $quando, 'texto' => Crypt::encryptString(mb_substr($p['texto'], 0, 30000)), 'hash' => $hash,
                        'profissional' => mb_substr($p['profissional'], 0, 120) ?: null, 'conselho' => mb_substr($p['conselho'], 0, 40) ?: null, 'arquivo' => $arquivo !== null ? mb_substr($arquivo, 0, 120) : null, 'created_by' => $autorId]);
                }
            }

            return compact('novos', 'repetidos', 'historicos', 'historicos_repetidos', 'erros');
        };

        return $gravar ? DB::transaction($trabalho) : $trabalho();
    }

    /** @return list<array{id: int, data: string, profissional: ?string, conselho: ?string, texto: string}> só para quem pode ler prontuário */
    public function doPaciente(int $businessId, int $contactId): array
    {
        return DB::table('clinica_historicos')->where('business_id', $businessId)->where('contact_id', $contactId)->orderByDesc('data')->orderByDesc('id')->limit(300)->get()
            ->map(fn ($h) => ['id' => (int) $h->id, 'data' => (string) $h->data, 'profissional' => $h->profissional, 'conselho' => $h->conselho, 'texto' => Crypt::decryptString($h->texto)])->all();
    }

    /** @param  array<string, string>  $p */
    private function cadastrar(int $businessId, int $autorId, array $p, string $cpf, ?string $nasc): int
    {
        return (int) Contact::create(['business_id' => $businessId, 'type' => 'customer', 'contact_type' => 'person', 'name' => mb_substr($p['nome'], 0, 191), 'mobile' => mb_substr($p['celular'], 0, 30), 'dob' => $nasc,
                        'cpf_cnpj' => $cpf ?: null, 'tax_number' => $cpf ?: null, 'contact_status' => 'active', 'email' => filter_var($p['email'], FILTER_VALIDATE_EMAIL) ?: null, 'created_by' => $autorId])->id;
    }

    /** @return list<list<string|null>> linhas com texto; célula entre aspas pode ter quebra de linha */
    private static function ler(string $conteudo, string $sep): array
    {
        $f = fopen('php://temp', 'r+b');
        fwrite($f, $conteudo);
        rewind($f);
        $linhas = [];
        while (($l = fgetcsv($f, null, $sep, '"', '')) !== false) {
            if (trim(implode('', array_map('strval', $l))) !== '') {
                $linhas[] = $l;
            }
        }
        fclose($f);

        return $linhas;
    }

    /** Data de verdade e que já passou, em dd/mm/aaaa ou aaaa-mm-dd. */
    private static function data(string $s): ?string
    {
        $s = trim(explode(' ', $s)[0]);
        foreach (['d/m/Y', 'Y-m-d'] as $f) {
            // Comparar de volta recusa 31/02, que o PHP viraria 03/03 sem avisar.
            $dt = Carbon::hasFormat($s, $f) ? Carbon::createFromFormat($f, $s) : null;
            if ($dt?->format($f) === $s) {
                return $dt->toDateString() <= now()->toDateString() ? $dt->toDateString() : null;
            }
        }

        return null;
    }

    private static function digitos(?string $s): string
    {
        return (string) preg_replace('/\D/', '', (string) $s);
    }

    private static function chave(string $nome, ?string $celular): string
    {
        return mb_strtolower((string) preg_replace('/\s+/', ' ', trim($nome))).'|'.substr(self::digitos($celular), -8);
    }

    private static function cpfValido(string $c): bool
    {
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            for ($s = 0, $i = 0; $i < $t; $i++) {
                $s += (int) $c[$i] * ($t + 1 - $i);
            }
            if ((int) $c[$t] !== ($s * 10 % 11) % 10) {
                return false;
            }
        }

        return true;
    }
}
