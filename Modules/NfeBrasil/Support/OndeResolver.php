<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

/**
 * O botão que acompanha a recusa: para onde a pessoa vai resolver sozinha o que impediu a nota.
 * A forma é a mesma do NCM padrão (R-NFE-022): `{label, url}`, que as telas de emissão mostram como link.
 * Nome e endereço fixos ficam em `resources/dados/recusas-da-nota.json`, que as telas também leem.
 */
final class OndeResolver
{
    /** @var array<string,mixed>|null */
    private static ?array $dados = null;

    /** @return array{destinos:array<string,array{label:string,url:string}>,sefaz:array<string,array{titulo:string,passos:list<string>,passosComVenda?:list<string>,acoes:list<string>}>} */
    public static function dados(): array
    {
        return self::$dados ??= json_decode((string) file_get_contents(resource_path('dados/recusas-da-nota.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array{label:string,url:string} */
    private static function destino(string $nome): array
    {
        return self::dados()['destinos'][$nome];
    }

    /** @return array{label:string,url:string} */
    public static function nfse(): array
    {
        return self::destino('nfse');
    }

    /** @return array{label:string,url:string} */
    public static function certificado(): array
    {
        return self::destino('certificado');
    }

    /** @return array{label:string,url:string} */
    public static function empresa(): array
    {
        return self::destino('empresa');
    }

    /** @return array{label:string,url:string} */
    public static function lojas(): array
    {
        return self::destino('lojas');
    }

    /** @return array{label:string,url:string} */
    public static function tributacao(): array
    {
        return self::destino('tributacao');
    }

    /** @return array{label:string,url:string} */
    public static function naturezaDosProdutos(): array
    {
        return self::destino('naturezaDosProdutos');
    }

    /** @return array{label:string,url:string} */
    public static function notas(): array
    {
        return self::destino('notas');
    }

    /** @return array{label:string,url:string} */
    public static function produto(int $id): array
    {
        return ['label' => 'Abrir o produto', 'url' => "/products/{$id}/edit"];
    }

    /**
     * @param string|null $campo campo da aba Endereço que falta (endereco, bairro, cidade, uf ou cep): abre nela, com ele em foco
     *
     * @return array{label:string,url:string}
     */
    public static function cliente(int $id, ?string $campo = null): array
    {
        return ['label' => 'Abrir o cadastro do cliente', 'url' => "/contacts/{$id}".($campo === null ? '' : "?tab=endereco&campo={$campo}")];
    }

    /** @return array{label:string,url:string} a venda na aba Fiscal da gaveta, onde ficam os botões de emitir; /sells/ID não tem nenhum (UC-VSHOW-47) */
    public static function venda(int $id): array
    {
        return ['label' => 'Abrir a venda', 'url' => "/sells?open={$id}&aba=fiscal"];
    }

    /** @return array{label:string,url:string} a nota na lista, com o passo a passo da recusa */
    public static function nota(int $id): array
    {
        return ['label' => 'Ver o que fazer', 'url' => "/fiscal/nfe?tab=todos&status=rejeitadas&nota={$id}"];
    }

    /**
     * O erro é do sistema: em vez de link, a tela mostra um botão que abre o chamado com este texto (Voz do Cliente).
     *
     * @return array{label:string,url:null,avisar:string}
     */
    public static function equipe(string $texto): array
    {
        return ['label' => 'Avisar a equipe', 'url' => null, 'avisar' => mb_substr($texto, 0, 1000)];
    }
}
