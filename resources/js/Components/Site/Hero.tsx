import { Button } from '@/Components/ui/button';
import OrcamentoExemplo from '@/Components/Site/OrcamentoExemplo';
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
  badge: 'Comunicação visual · Loja de roupa',
  title_top: 'Da medida da lona',
  title_mid: 'à aprovação',
  title_bottom: 'pelo celular.',
  subtitle:
    'Escolha o material e o acabamento, informe as medidas e envie o orçamento por link. O cliente aprova no celular, sem senha.',
  cta_primary: 'Agendar demonstração',
  cta_secondary: 'Ver recursos',
};

function extractHeroMeta(page?: HeroPage | null): Partial<typeof FALLBACK_HERO> {
  if (!page) return {};
  const meta = page.pageMeta ?? page.page_meta ?? null;
  if (!meta || meta.length === 0) {
    return page.title ? { title_top: page.title } : {};
  }
  const out: Record<string, string> = {};
  for (const item of meta) {
    if (!item?.meta_key) continue;
    const match = /^hero_(badge|title_top|title_mid|title_bottom|subtitle|cta_primary|cta_secondary)$/.exec(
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
    <section className="overflow-hidden bg-gradient-to-br from-background via-background to-primary/10">
      <div className="mx-auto grid max-w-7xl gap-14 px-4 pb-20 pt-14 sm:px-6 sm:pt-20 lg:grid-cols-2 lg:gap-16 lg:px-8 lg:pb-32 lg:pt-28">
        <div className="flex flex-col justify-center">
          <p className="text-sm font-medium text-muted-foreground">{hero.badge}</p>

          <motion.h1
            initial={{ opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ ...baseTransition, delay: 0 }}
            className="mt-5 text-balance text-4xl font-semibold leading-none tracking-tighter text-foreground sm:text-6xl lg:text-5xl xl:text-6xl"
          >
            <span className="block text-foreground">{hero.title_top}</span>
            <span className="block text-primary">{hero.title_mid}</span>
            <span className="block text-primary">{hero.title_bottom}</span>
          </motion.h1>

          <motion.p
            initial={{ opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ ...baseTransition, delay: reduceMotion ? 0 : 0.15 }}
            className="mt-6 max-w-xl text-lg leading-relaxed text-muted-foreground"
          >
            {hero.subtitle}
          </motion.p>

          <motion.div
            initial={{ opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ ...baseTransition, delay: reduceMotion ? 0 : 0.3 }}
            className="mt-9 flex flex-col gap-3 sm:flex-row"
          >
            <Button size="lg" asChild>
              <a href="/c/contact-us">{hero.cta_primary}</a>
            </Button>
            <Button size="lg" variant="outline" asChild>
              <a href="#recursos">{hero.cta_secondary}</a>
            </Button>
          </motion.div>

          <div className="mt-6 flex flex-col gap-2 text-sm text-muted-foreground">
            <span>Demonstração de 30 minutos · Atendimento em português.</span>
            <a
              href="/pricing"
              className="inline-flex w-fit items-center gap-1 font-medium text-primary hover:underline"
            >
              Comparar planos
              <span aria-hidden>→</span>
            </a>
          </div>
        </div>

        <div className="flex items-center justify-center lg:justify-end">
          <OrcamentoExemplo />
        </div>
      </div>
    </section>
  );
}
