<?php

namespace Modules\Captacao\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Página oficial que o robô lê todo dia atrás de editais (captacao_editais_paginas · ADR 0504 D4).
 *
 * SEM business_id, por decisão da ADR 0504: é a lista da plataforma, igual para toda empresa, e não
 * guarda dado de empresa nem dado pessoal. Contrato em governance/multi-tenant-global-model-contract.json.
 *
 * @property int $id
 * @property string $nome
 * @property string $url
 * @property string $url_hash
 * @property bool $ativa
 * @property string|null $ultimo_hash
 * @property \Illuminate\Support\Carbon|null $lida_em
 * @property string|null $ultimo_erro
 */
class PaginaDeEditais extends Model
{
    protected $table = 'captacao_editais_paginas';

    protected $fillable = ['nome', 'url', 'url_hash', 'ativa', 'ultimo_hash', 'lida_em', 'ultimo_erro'];

    protected $casts = ['ativa' => 'boolean', 'lida_em' => 'datetime'];

    /** Cadastra a página (ou devolve a que já tem a mesma url). */
    public static function cadastrar(string $nome, string $url): self
    {
        return self::firstOrCreate(['url_hash' => hash('sha256', $url)], ['nome' => $nome, 'url' => $url, 'ativa' => true]);
    }

    public function editais(): HasMany
    {
        return $this->hasMany(EditalDoCatalogo::class, 'pagina_id');
    }
}
