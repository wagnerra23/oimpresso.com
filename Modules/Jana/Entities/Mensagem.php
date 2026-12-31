<?php

namespace Modules\Jana\Entities;

use App\Concerns\BelongsToBusinessViaParent;
use Illuminate\Database\Eloquent\Model;

/**
 * Mensagem — append-only (ver GLOSSARY).
 *
 * Multi-tenant Tier 0 (ADR 0093): tenancy herdada via parent `conversa`
 * (jana_conversas.business_id) — defesa em profundidade Wave 7.
 */
class Mensagem extends Model
{
    use BelongsToBusinessViaParent;

    protected $table = 'jana_mensagens';

    /** Relação parent que carrega business_id (usada por ScopeByBusinessViaParent). */
    protected string $businessParentRelation = 'conversa';

    protected $fillable = [
        'conversa_id', 'role', 'content', 'tokens_in', 'tokens_out', 'motor', 'falhou',
    ];

    /** @var array<string, string> `motor`: fontes, redigido_por e para_ia da resposta do motor (UC-MOTOR-417) */
    protected $casts = ['motor' => 'array'];

    /** A tela da conversa não usa: não vai ao navegador. Os tokens são custo de IA (UC-JPERM-04). */
    protected $hidden = ['motor', 'falhou', 'tokens_in', 'tokens_out'];

    public const UPDATED_AT = null;

    public function conversa()
    {
        return $this->belongsTo(Conversa::class, 'conversa_id');
    }
}
