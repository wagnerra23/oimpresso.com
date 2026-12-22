<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tira do site público o texto de exemplo do instalador e a promessa sem prova.
 *
 * Medido em produção em 2026-12-22: a home mostrava três depoimentos de exemplo em inglês como se
 * fossem clientes, perguntas frequentes em inglês, e a página de contato abria com "Contact Us".
 * Os destaques prometiam CT-e, MDF-e e nota fiscal homologada, que não existem ou não têm uso real
 * (memory/requisitos/_Geral/O-QUE-FAZ-HOJE.md).
 *
 * Idempotente e conservadora: só mexe no registro que AINDA é o texto antigo. O que alguém editou
 * no painel fica intocado. Os depoimentos são desativados, não apagados. `down()` não volta atrás
 * de propósito: o texto antigo não deve reaparecer.
 */
return new class extends Migration
{
    /** Cópia de FALLBACK_FEATURES (resources/js/Components/Site/FeatureGrid.tsx). */
    public const DESTAQUES = [
        ['icon' => '📐', 'title' => 'Orçamento por m²', 'description' => 'O preço sai pela medida, com o material e o acabamento do seu catálogo.'],
        ['icon' => '✅', 'title' => 'Aprovação pelo link', 'description' => 'O cliente abre o link no celular e aprova, sem senha.'],
        ['icon' => '🏭', 'title' => 'Ordem de serviço por etapas', 'description' => 'Da arte à instalação, um clique por etapa.'],
        ['icon' => '📅', 'title' => 'Agenda de instalação', 'description' => 'Marque o instalador e abra a instalação pela ordem de serviço.'],
        ['icon' => '🛒', 'title' => 'Venda de balcão', 'description' => 'Vários itens, desconto e pagamento em dinheiro e cartão na mesma venda.'],
        ['icon' => '📦', 'title' => 'Compras', 'description' => 'Lance a compra de material já recebida, com filial e fornecedor.'],
        ['icon' => '💳', 'title' => 'Contas a receber', 'description' => 'Veja quem está devendo e dê baixa em 2 cliques.'],
        ['icon' => '🧑‍💼', 'title' => 'Jana, sua funcionária virtual', 'description' => 'Ela traz as decisões do dia; você aprova ou recusa.'],
    ];

    /** Cópia de FALLBACK_FAQS (resources/js/Components/Site/Faqs.tsx). */
    public const PERGUNTAS = [
        ['question' => 'O oimpresso atende quais ramos?', 'answer' => 'Comunicação visual e loja de roupa. Na demonstração você vê as telas do seu ramo.'],
        ['question' => 'Preciso instalar algo no computador?', 'answer' => 'Não. Você abre no navegador do computador ou do celular.'],
        ['question' => 'Já posso emitir nota fiscal?', 'answer' => 'Ainda não prometemos nota fiscal para cliente novo. Até a primeira nota de teste sair com o seu certificado, você continua emitindo onde emite hoje.'],
        ['question' => 'Quem coloca o sistema para funcionar?', 'answer' => 'Nós. A implantação inclui o cadastro dos seus materiais e o treinamento da equipe.'],
    ];

    private const DEPOIMENTOS = [
        'David Parr' => '%one of the backbones of our business%',
        'Tim Johnson' => '%designed to help my business run more smoothly%',
        'Krishna Watt' => '%We have used this for 9 months now%',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('cms_pages') || ! Schema::hasTable('cms_page_metas') || ! Schema::hasTable('cms_site_details')) {
            return;
        }

        foreach (self::DEPOIMENTOS as $nome => $trecho) {
            DB::table('cms_pages')->where('type', 'testimonial')->where('title', $nome)
                ->where('content', 'like', $trecho)
                ->update(['is_enabled' => 0, 'updated_at' => now()]);
        }

        DB::table('cms_pages')->where('type', 'page')->where('layout', 'contact')->where('title', 'Contact Us')
            ->update([
                'title' => 'Fale com a gente',
                'content' => '<p>Conte o que a sua empresa faz e marcamos uma demonstração de 30 minutos.</p>',
                'updated_at' => now(),
            ]);

        $faqs = DB::table('cms_site_details')->where('site_key', 'faqs')->first();
        $lista = $faqs ? json_decode((string) $faqs->site_value, true) : null;
        if (str_starts_with((string) ($lista[0]['question'] ?? ''), 'Why should we switch to cloud-based')) {
            DB::table('cms_site_details')->where('id', $faqs->id)->update([
                'site_value' => json_encode(self::PERGUNTAS, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }

        $homeId = DB::table('cms_pages')->where('type', 'page')->where('layout', 'home')->value('id');
        $meta = $homeId ? DB::table('cms_page_metas')->where('cms_page_id', $homeId)->where('meta_key', 'feature')->first() : null;
        $atual = $meta ? json_decode((string) $meta->meta_value, true) : null;
        if (($atual['title'] ?? null) === 'Oito módulos. Uma plataforma.'
            && ($atual['content'][4]['title'] ?? null) === 'NF-e, NFC-e e NFS-e') {
            DB::table('cms_page_metas')->where('id', $meta->id)->update([
                'meta_value' => json_encode([
                    'id' => (string) $meta->id,
                    'title' => 'Do orçamento à instalação, num lugar só.',
                    'description' => 'O pedido segue da medida ao recebimento sem trocar de sistema.',
                    'content' => self::DESTAQUES,
                ], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Sem volta: o texto de exemplo em inglês não deve reaparecer no site.
    }
};
