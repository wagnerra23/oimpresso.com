<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contact;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Traz os pacientes de outro sistema por planilha CSV: nome, celular, nascimento, CPF e e-mail. Quem já
 * existe (mesmo CPF, ou mesmo nome e celular) não entra de novo, então repetir o arquivo é seguro.
 */
final class ImportacaoDePacientes
{
    private const COLUNAS = [
        'nome' => ['nome', 'paciente', 'nome completo', 'name'], 'celular' => ['celular', 'telefone', 'whatsapp', 'fone', 'mobile'],
        'nascimento' => ['nascimento', 'data de nascimento', 'dt nascimento', 'data nascimento'], 'cpf' => ['cpf', 'documento'], 'email' => ['email', 'e-mail'],
    ];

    /** @return array{novos: int, repetidos: int, erros: list<string>} */
    public function processar(int $businessId, int $autorId, string $conteudo, bool $gravar): array
    {
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }
        $linhas = array_values(array_filter(preg_split('/\R/', ltrim($conteudo, "\xEF\xBB\xBF")) ?: [], fn ($l) => trim($l) !== ''));
        if (count($linhas) < 2) {
            throw new DomainException('O arquivo está vazio. A primeira linha tem os nomes das colunas.');
        }
        if (count($linhas) > 10001) {
            throw new DomainException('Envie até 10 mil pacientes por arquivo.');
        }
        $sep = substr_count($linhas[0], ';') >= substr_count($linhas[0], ',') ? ';' : ',';
        $cab = array_map(fn ($c) => mb_strtolower(trim((string) $c)), str_getcsv($linhas[0], $sep, '"', ''));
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
        $trabalho = function () use ($businessId, $autorId, $linhas, $sep, $pos, $gravar): array {
            $porCpf = [];
            $porNome = [];
            foreach (DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->get(['name', 'mobile', 'cpf_cnpj', 'tax_number']) as $c) {
                foreach ([$c->cpf_cnpj, $c->tax_number] as $doc) {
                    ($d = self::digitos($doc)) !== '' && $porCpf[$d] = true;
                }
                $porNome[self::chave((string) $c->name, $c->mobile)] = true;
            }
            $novos = 0;
            $repetidos = 0;
            $erros = [];
            foreach (array_slice($linhas, 1) as $i => $l) {
                $v = str_getcsv($l, $sep, '"', '');
                $p = array_map(fn ($c) => trim((string) ($v[$c] ?? '')), $pos) + ['celular' => '', 'nascimento' => '', 'cpf' => '', 'email' => ''];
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
                $nasc = null;
                if ($p['nascimento'] !== '') {
                    foreach (['d/m/Y', 'Y-m-d'] as $f) {
                        // Comparar de volta recusa 31/02, que o PHP viraria 03/03 sem avisar.
                        $dt = Carbon::hasFormat($p['nascimento'], $f) ? Carbon::createFromFormat($f, $p['nascimento']) : null;
                        $dt?->format($f) === $p['nascimento'] && $nasc ??= $dt->toDateString();
                    }
                    if ($nasc === null || $nasc > now()->toDateString()) {
                        $erros[] = "Linha {$n}: data de nascimento não confere.";

                        continue;
                    }
                }
                $chave = self::chave($p['nome'], $p['celular']);
                if (($cpf !== '' && isset($porCpf[$cpf])) || isset($porNome[$chave])) {
                    $repetidos++;

                    continue;
                }
                $cpf !== '' && $porCpf[$cpf] = true;
                $porNome[$chave] = true;
                $novos++;
                if ($gravar) {
                    Contact::create(['business_id' => $businessId, 'type' => 'customer', 'name' => mb_substr($p['nome'], 0, 191), 'mobile' => mb_substr($p['celular'], 0, 30), 'dob' => $nasc,
                        'cpf_cnpj' => $cpf ?: null, 'tax_number' => $cpf ?: null, 'contact_status' => 'active', 'email' => filter_var($p['email'], FILTER_VALIDATE_EMAIL) ?: null, 'created_by' => $autorId]);
                }
            }

            return compact('novos', 'repetidos', 'erros');
        };

        return $gravar ? DB::transaction($trabalho) : $trabalho();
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
