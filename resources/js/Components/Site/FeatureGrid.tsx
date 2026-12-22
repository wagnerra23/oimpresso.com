import { motion, useReducedMotion } from 'framer-motion';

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
    icon: '🧑‍💼',
    title: 'Jana, sua funcionária virtual',
    description: 'Ela traz as decisões do dia; você aprova ou recusa.',
  },
];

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
  const reduceMotion = useReducedMotion();
  const destaques = extractDestaques(page);
  const features = destaques?.itens ?? extractFeaturesFromMeta(page) ?? FALLBACK_FEATURES;

  return (
    <section id="recursos" className="py-20 sm:py-28">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div className="mx-auto max-w-2xl text-center">
          <span className="text-xs font-semibold uppercase tracking-wider text-primary">
            Tudo num lugar
          </span>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
            {destaques?.titulo ?? 'Do orçamento à instalação, num lugar só.'}
          </h2>
          <p className="mt-4 text-base text-muted-foreground">
            {destaques?.descricao ??
              'O pedido segue da medida ao recebimento sem trocar de sistema.'}
          </p>
        </div>

        <div className="mt-14 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {features.map((feature, idx) => (
            <motion.div
              key={feature.title}
              initial={{ opacity: 0, y: 20 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true, amount: 0.2 }}
              transition={{
                duration: reduceMotion ? 0 : 0.45,
                delay: reduceMotion ? 0 : idx * 0.06,
              }}
              className="group relative rounded-xl border border-border bg-card p-6 transition-all hover:border-primary/50 hover:shadow-lg"
            >
              <div
                className="flex h-11 w-11 items-center justify-center rounded-lg bg-primary/10 text-2xl"
                aria-hidden
              >
                {feature.icon}
              </div>
              <h3 className="mt-4 text-base font-semibold text-foreground">{feature.title}</h3>
              <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                {feature.description}
              </p>
            </motion.div>
          ))}
        </div>
      </div>
    </section>
  );
}
