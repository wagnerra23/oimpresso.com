import { motion, useReducedMotion } from 'framer-motion';
import { Grid } from '@/Components/layout';

interface Statistic {
  value?: string;
  label?: string;
  title?: string;
  number?: string;
}

interface SocialProofProps {
  statistics?: Statistic[] | null;
}

// Sem número no cadastro, o bloco some: o site não mostra número que ninguém mediu.
function normalizeStats(input: SocialProofProps['statistics']): { value: string; label: string }[] {
  if (!input || !Array.isArray(input) || input.length === 0) {
    return [];
  }

  return input
    .map((stat) => ({
      value: (stat.value ?? stat.number ?? '').toString(),
      label: (stat.label ?? stat.title ?? '').toString(),
    }))
    .filter((stat) => stat.value || stat.label);
}

export default function SocialProof({ statistics }: SocialProofProps) {
  const reduceMotion = useReducedMotion();
  const list = normalizeStats(statistics);

  if (list.length === 0) return null;

  return (
    <section className="border-b border-border bg-muted/20 py-14">
      <Grid gap={6} className="mx-auto max-w-7xl px-4 sm:grid-cols-3 sm:px-6 lg:px-8">
        {list.map((stat, idx) => (
          <motion.div
            key={`${stat.label}-${idx}`}
            initial={{ opacity: 0, y: 12 }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once: true, amount: 0.3 }}
            transition={{ duration: reduceMotion ? 0 : 0.4, delay: reduceMotion ? 0 : idx * 0.1 }}
            className="text-center"
          >
            <div className="text-3xl font-bold tracking-tight text-foreground">{stat.value}</div>
            <div className="mt-1 text-sm text-muted-foreground">{stat.label}</div>
          </motion.div>
        ))}
      </Grid>
    </section>
  );
}
