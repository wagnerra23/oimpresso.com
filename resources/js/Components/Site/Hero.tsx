import { Button } from '@/Components/ui/button';
import TelaDoSistema from '@/Components/Site/TelaDoSistema';
import { Grid, Stack } from '@/Components/layout';
import { motion, useReducedMotion } from 'framer-motion';

interface CmsPageMeta {
  meta_key?: string;
  meta_value?: string;
}

interface HeroPage {
  title?: string | null;
  content?: string | null;
  pageMeta?: CmsPageMeta[] | null;
  page_meta?: CmsPageMeta[] | null;
}

interface HeroProps {
  page?: HeroPage | null;
}

const FALLBACK_HERO = {
  title_top: 'Do orçamento à instalação,',
  title_mid: 'sem perder dinheiro no caminho.',
  title_bottom: '',
  subtitle:
    'Sistema para empresas de comunicação visual. O preço sai pela medida, o cliente aprova pelo celular e a equipe sabe o que produzir.',
  cta_primary: 'Agendar demonstração',
  cta_secondary: 'Ver um exemplo de preço',
};

const CELULARES = [
  {
    src: '/img/site/aprovacao.webp',
    alt: 'Orçamento de uma lona aberto no celular do cliente, com o botão de aceitar',
    legenda: 'O cliente aprova',
    desce: false,
  },
  {
    src: '/img/site/instalacao.webp',
    alt: 'Instalação aberta no celular do instalador, com fotos e assinatura do cliente',
    legenda: 'O instalador conclui',
    desce: true,
  },
];

function extractHeroMeta(page?: HeroPage | null): Partial<typeof FALLBACK_HERO> {
  if (!page) return {};
  const meta = page.pageMeta ?? page.page_meta ?? null;
  if (!meta || meta.length === 0) {
    return page.title ? { title_top: page.title } : {};
  }
  const out: Record<string, string> = {};
  for (const item of meta) {
    if (!item?.meta_key) continue;
    const match = /^hero_(title_top|title_mid|title_bottom|subtitle|cta_primary|cta_secondary)$/.exec(
      item.meta_key,
    );
    if (!match || !match[1]) continue;
    out[match[1]] = item.meta_value ?? '';
  }
  return out;
}

export default function Hero({ page }: HeroProps) {
  const reduceMotion = useReducedMotion();
  const baseTransition = reduceMotion ? { duration: 0 } : { duration: 0.6 };
  const hero = { ...FALLBACK_HERO, ...extractHeroMeta(page) };

  return (
    <section className="overflow-hidden border-b border-border bg-primary/5">
      <Grid gap={12} className="mx-auto max-w-7xl items-center px-4 py-16 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-24">
        <div>
          <motion.h1
            initial={{ opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={baseTransition}
            className="text-4xl font-bold leading-tight tracking-tight text-foreground sm:text-5xl"
          >
            {[hero.title_top, hero.title_mid, hero.title_bottom].filter(Boolean).join(' ')}
          </motion.h1>
          <p className="mt-6 max-w-xl text-lg leading-relaxed text-muted-foreground">{hero.subtitle}</p>
          <Stack gap={3} className="mt-8 sm:flex-row">
            <Button size="lg" asChild>
              <a href="/c/contact-us">{hero.cta_primary}</a>
            </Button>
            <Button size="lg" variant="outline" asChild>
              <a href="#exemplo">{hero.cta_secondary}</a>
            </Button>
          </Stack>
          <p className="mt-4 text-sm text-muted-foreground">Demonstração de 30 minutos, com alguém da nossa equipe.</p>
        </div>

        <Grid cols={2} gap={5} className="mx-auto w-full max-w-xl items-start">
          {CELULARES.map((c) => (
            <figure key={c.src} className={c.desce ? 'mt-10 sm:mt-16' : undefined}>
              <TelaDoSistema src={c.src} alt={c.alt} width={780} height={1360} formato="celular" prioridade />
              <figcaption className="mt-3 text-center text-sm font-semibold text-foreground">{c.legenda}</figcaption>
            </figure>
          ))}
        </Grid>
      </Grid>
    </section>
  );
}
