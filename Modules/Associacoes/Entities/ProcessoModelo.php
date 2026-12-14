<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo de processo da associação (assoc_processo_modelos · US-ASSOC-008 · ADR 0463 D4).
 * Processo novo é cadastro, não código: etapas (nome + prazo em dias), checklist de documentos
 * (tipos do {@see \Modules\Associacoes\Services\CatalogoDeDocumentos}) e documento de apoio do site.
 *
 * @property int $id
 * @property int $business_id
 * @property string|null $chave
 * @property string $nome
 * @property string $categoria
 * @property string|null $descricao
 * @property list<array{nome: string, prazo_dias: int|null}> $etapas
 * @property list<string>|null $documentos
 * @property string|null $modelo_url
 * @property bool $ativo
 */
class ProcessoModelo extends Model
{
    use HasBusinessScope;

    public const CATEGORIAS = ['associacao', 'cadastro_oficial', 'direito'];

    protected $table = 'assoc_processo_modelos';

    protected $fillable = ['business_id', 'chave', 'nome', 'categoria', 'descricao', 'etapas', 'documentos', 'modelo_url', 'ativo', 'created_by'];

    protected $casts = ['etapas' => 'array', 'documentos' => 'array', 'ativo' => 'boolean'];
}
