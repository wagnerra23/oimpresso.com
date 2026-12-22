import {
  CalendarDays, CircleCheck, ClipboardList, CreditCard, Package, Ruler, ShoppingCart, Sparkles, type LucideIcon,
} from 'lucide-react';
import { Grid, Inline } from '@/Components/layout';

interface Feature {
  title: string;
  description: string;
  icon: string;
}

interface CmsPageMeta {
  meta_key?: string;
  meta_value?: string;
}

interface CmsPage {
  pageMeta?: CmsPageMeta[] | null;
  page_meta?: CmsPageMeta[] | null;
  content?: string | null;
}

interface FeatureGridProps {
  page?: CmsPage | null;
}

const FALLBACK_FEATURES: Feature[] = [
  {
    icon: '📐',
    title: 'Orçamento por m²',
    description: 'O preço sai pela medida, com o material e o acabamento do seu catálogo.',
  },
  {
    icon: '✅',
    title: 'Aprovação pelo link',
    description: 'O cliente abre o link no celular e aprova, sem senha.',
  },
  {
    icon: '🏭',
    title: 'Ordem de serviço por etapas',
    description: 'Da arte à instalação, um clique por etapa.',
  },
  {
    icon: '📅',
    title: 'Agenda de instalação',
    description: 'Marque o instalador e abra a instalação pela ordem de serviço.',
  },
  {
    icon: '🛒',
    title: 'Venda de balcão',
    description: 'Vários itens, desconto e pagamento em dinheiro e cartão na mesma venda.',
  },
  {
    icon: '📦',
    title: 'Compras',
    description: 'Lance a compra de material já recebida, com filial e fornecedor.',
  },
  {
    icon: '💳',
    title: 'Contas a receber',
    description: 'Veja quem está devendo e dê baixa em 2 cliques.',
  },
  {
    icon: '✨',
    title: 'Jana, sua funcionária virtual',
    description: 'Ela traz as decisões do dia; você aprova ou recusa.',
  },
];

// O painel grava emoji; o site desenha o ícone do sistema. Emoji fora desta lista cai no brilho.
const ICONES: Record<string, LucideIcon> = {
  '📐': Ruler, '✅': CircleCheck, '🏭': ClipboardList, '📅': CalendarDays, '🛒': ShoppingCart, '📦': Package, '💳': CreditCard,
};

const TITULO_PADRAO = 'Do orçamento à instalação, num lugar só.';

// Já contados com tela nas seções de cima. Somem daqui só enquanto o texto é o padrão:
// destaque editado no painel aparece sempre.
const JA_CONTADOS = ['Orçamento por m²', 'Aprovação pelo link', 'Ordem de serviço por etapas', 'Agenda de instalação', 'Jana, sua funcionária virtual'];

function repetido(f: Feature): boolean {
  const padrao = FALLBACK_FEATURES.find((p) => p.title === f.title);
  return JA_CONTADOS.includes(f.title) && padrao?.description === f.description;
}

interface Destaques {
  titulo: string | null;
  descricao: string | null;
  itens: Feature[] | null;
}

/**
 * Registro `feature` da página `layout=home` — o que o painel do CMS grava (thread Cms/01
 * fase 2b): `{ title, description, content: [{ icon, title, description }] }`.
 *
 * Ícone em classe FontAwesome (`fas fa-cloud`, herança do seed do UltimatePOS) não é emoji:
 * desenhado aqui viraria o TEXTO "fas fa-cloud". Cai no ✨.
 */
function extractDestaques(page?: CmsPage | null): Destaques | null {
  const meta = page?.pageMeta ?? page?.page_meta ?? null;
  const bruto = meta?.find((m) => m?.meta_key === 'feature')?.meta_value;
  if (!bruto) return null;
  try {
    const j = JSON.parse(bruto) as { title?: string; description?: string; content?: Partial<Feature>[] };
    const itens = (j.content ?? [])
      .filter((c) => c && typeof c.title === 'string' && c.title.trim() !== '')
      .map((c) => ({
        title: c.title as string,
        description: c.description ?? '',
        icon: !c.icon || c.icon.includes('fa-') ? '✨' : c.icon,
      }));
    return {
      titulo: j.title?.trim() || null,
      descricao: j.description?.trim() || null,
      itens: itens.length > 0 ? itens : null,
    };
  } catch {
    return null;
  }
}

function extractFeaturesFromMeta(page?: CmsPage | null): Feature[] | null {
  if (!page) return null;
  const meta = page.pageMeta ?? page.page_meta ?? null;
  if (!meta || meta.length === 0) return null;

  const features: Feature[] = [];
  for (const item of meta) {
    if (!item?.meta_key) continue;
    const match = /^feature_(\d+)_(title|description|icon)$/.exec(item.meta_key);
    if (!match || !match[1] || !match[2]) continue;
    const idx = parseInt(match[1], 10);
    const field = match[2] as 'title' | 'description' | 'icon';
    features[idx] = features[idx] ?? { title: '', description: '', icon: '✨' };
    (features[idx] as any)[field] = item.meta_value ?? '';
  }
  const compact = features.filter((f) => f && f.title);
  return compact.length > 0 ? compact : null;
}

export default function FeatureGrid({ page }: FeatureGridProps) {
  const destaques = extractDestaques(page);
  const features = (destaques?.itens ?? extractFeaturesFromMeta(page) ?? FALLBACK_FEATURES).filter((f) => !repetido(f));
  const titulo = destaques?.titulo && destaques.titulo !== TITULO_PADRAO ? destaques.titulo : 'Também no sistema';

  if (features.length === 0) return null;

  return (
    <section className="border-b border-border bg-muted/40 py-16">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <h2 className="text-2xl font-bold tracking-tight text-foreground">{titulo}</h2>
        <Grid gap={8} className="mt-8 sm:grid-cols-2 lg:grid-cols-3">
          {features.map((feature) => {
            const Icone = ICONES[feature.icon] ?? Sparkles;
            return (
              <Inline key={feature.title} gap={4} align="start">
                <Icone className="mt-0.5 size-6 shrink-0 text-primary" aria-hidden />
                <div>
                  <h3 className="text-base font-semibold text-foreground">{feature.title}</h3>
                  <p className="mt-1 text-sm leading-relaxed text-muted-foreground">{feature.description}</p>
                </div>
              </Inline>
            );
          })}
        </Grid>
      </div>
    </section>
  );
}
