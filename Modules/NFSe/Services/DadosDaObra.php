<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

/**
 * Quando a NFS-e leva os dados da obra e quando o material sai da base do ISS. A lista é a da Sefin nacional (rejeições
 * E0370, falta a obra, e E0372, obra em serviço que não é de obra); a do material é a da LC 116/2003, art. 7º, § 2º, I.
 */
final class DadosDaObra
{
    /** cTribNac que exigem o grupo da obra. */
    public const EXIGEM = ['070201', '070202', '070401', '070501', '070502', '070601', '070602', '070701', '070801', '071701', '071901', '141403', '141404'];

    /** Subitens em que o material fornecido por quem presta sai da base do ISS. */
    public const COM_MATERIAL = ['0702', '0705'];

    /** @param array<string,mixed> $dados do formulário @return array<string,string> campo => o que falta */
    public static function problemas(string $cTribNac, array $dados): array
    {
        $obra = array_filter((array) ($dados['obra'] ?? []));
        if (! in_array($cTribNac, self::EXIGEM, true)) {
            $erros = $obra === [] ? [] : ['obra.cno' => 'Este serviço não é de obra: a prefeitura recusa a nota com os dados dela.'];
        } elseif (! empty($obra['cno'])) {
            $erros = [];
        } elseif ($obra === []) {
            $erros = ['obra.cno' => 'Serviço de obra leva o número dela no CNO ou o endereço completo.'];
        } else {
            $erros = array_map(fn (): string => 'Sem o número no CNO, o endereço da obra vai completo: CEP, rua, número e bairro.',
                array_diff_key(['obra.cep' => 1, 'obra.endereco' => 1, 'obra.numero' => 1, 'obra.bairro' => 1], array_combine(array_map(fn ($c): string => "obra.{$c}", array_keys($obra)), $obra)));
        }
        if ((float) ($dados['material_iss'] ?? 0) > 0 && ! in_array(substr($cTribNac, 0, 4), self::COM_MATERIAL, true)) {
            $erros['material_iss'] = 'Só os serviços 7.02 e 7.05 tiram o material da base do ISS (LC 116/2003, art. 7º).';
        }

        return $erros;
    }

    /** Como a obra vai na nota: o CEP só com números. @param array<string,mixed>|null $obra @return array<string,string>|null */
    public static function limpa(?array $obra): ?array
    {
        $obra = array_filter(array_map(fn ($v): string => trim((string) $v), (array) $obra));
        if (isset($obra['cep'])) {
            $obra['cep'] = (string) preg_replace('/\D/', '', $obra['cep']);
        }

        return $obra === [] ? null : $obra;
    }
}
