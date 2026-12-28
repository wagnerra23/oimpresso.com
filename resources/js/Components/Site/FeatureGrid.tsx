import { motion, useReducedMotion } from 'framer-motion';
import { CalendarDays, CircleCheck, ListChecks, PackageCheck, Ruler, ShoppingBag, Sparkles, Wallet, type LucideIcon } from 'lucide-react';

interface Feature {
  title: string;
  description: string;
  icon: string | LucideIcon;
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

// O cadastro do CMS guarda o ícone como emoji; a tela desenha o traço equivalente, nunca o emoji.
// As chaves são o código do caractere salvo no banco. O que não está aqui aparece como foi cadastrado.
const ICONES: Record<string, LucideIcon> = {
  '\u{1F4D0}': Ruler,
  '\u{2705}': CircleCheck,
  '\u{1F3ED}': ListChecks,
  '\u{1F4C5}': CalendarDays,
  '\u{1F6D2}': ShoppingBag,
  '\u{1F4E6}': PackageCheck,
  '\u{1F4B3}': Wallet,
  '\u{2728}': Sparkles,
};

function IconeDoDestaque({ icon }: { icon: string | LucideIcon }) {
  const Icone = typeof icon === 'string' ? ICONES[icon] : icon;
  return Icone ? (
    <Icone aria-hidden className="size-6 text-primary" strokeWidth={1.75} />
  ) : (
    <span aria-hidden className="text-2xl leading-none">{icon as string}</span>
  );
}

const FALLBACK_FEATURES: Feature[] = [
  {
    icon: Ruler,
    title: 'Orçamento por m²',
    description: 'O preço sai pela medida, com o material e o acabamento do seu catálogo.',
  },
  {
    icon: CircleCheck,
    title: 'Aprovação pelo link',
    description: 'O cliente abre o link no celular e aprova, sem senha.',
  },
  {
    icon: ListChecks,
    title: 'Ordem de serviço por etapas',
    description: 'Da arte à instalação, um clique por etapa.',
  },
  {
    icon: CalendarDays,
    title: 'Agenda de instalação',
    description: 'Marque o instalador e abra a instalação pela ordem de serviço.',
  },
  {
    icon: ShoppingBag,
    title: 'Venda de balcão',
    description: 'Vários itens, desconto e pagamento em dinheiro e cartão na mesma venda.',
  },
  {
    icon: PackageCheck,
    title: 'Compras',
    description: 'Lance a compra de material já recebida, com filial e fornecedor.',
  },
  {
    icon: Wallet,
    title: 'Contas a receber',
    description: 'Veja quem está devendo e dê baixa em 2 cliques.',
  },
  {
    icon: Sparkles,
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
 * desenhado aqui viraria o TEXTO "fas fa-cloud". Cai no Sparkles.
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
        icon: !c.icon || (typeof c.icon === 'string' && c.icon.includes('fa-')) ? Sparkles : c.icon,
      }));
    // Ignora apenas o exemplo de desconto da campanha anterior, sem mudar o cadastro.
    const campanhaAntiga = j.title?.trim() === 'O cliente pediu 10% de desconto. Vale fechar?'
      && j.description?.trim().startsWith('Em um pedido de ')
      && j.description.includes('custos variáveis, a margem de contribuição cai');
    return {
      titulo: campanhaAntiga ? null : j.title?.trim() || null,
      descricao: campanhaAntiga ? null : j.description?.trim() || null,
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
    features[idx] = features[idx] ?? { title: '', description: '', icon: Sparkles };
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
    <section id="recursos" className="scroll-mt-16 py-20 sm:py-28">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div className="max-w-3xl">
          <h2 className="text-balance text-4xl font-semibold tracking-tight text-foreground sm:text-5xl">
            {destaques?.titulo ?? 'Do orçamento à instalação, num lugar só.'}
          </h2>
          <p className="mt-5 text-lg text-muted-foreground">
            {destaques?.descricao ??
              'O pedido segue da medida ao recebimento sem trocar de sistema.'}
          </p>
        </div>

        <div className="mt-14 overflow-hidden rounded-xl border border-border">
          {/* As células passam 1px da moldura: a borda de cada uma vira divisória, sem linha dupla. */}
          <div className="-mb-px -mr-px grid sm:grid-cols-2 lg:grid-cols-4">
            {features.map((feature, idx) => (
              <motion.div
                key={feature.title}
                initial={{ opacity: 0 }}
                whileInView={{ opacity: 1 }}
                viewport={{ once: true, amount: 0.2 }}
                transition={{
                  duration: reduceMotion ? 0 : 0.45,
                  delay: reduceMotion ? 0 : idx * 0.06,
                }}
                className="border-b border-r border-border bg-card p-7 transition-colors hover:bg-muted/40"
              >
                <IconeDoDestaque icon={feature.icon} />
                <h3 className="mt-6 text-base font-semibold text-foreground">{feature.title}</h3>
                <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                  {feature.description}
                </p>
              </motion.div>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}
