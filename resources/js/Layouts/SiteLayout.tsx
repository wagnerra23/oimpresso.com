import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import SiteHeader from '@/Components/Site/SiteHeader';
import SiteFooter from '@/Components/Site/SiteFooter';

// A família do produto (já carregada no app.tsx). O token `--font-sans` do Tailwind é a do sistema.
const FONTE = { fontFamily: '"IBM Plex Sans", ui-sans-serif, system-ui, sans-serif' };

interface SiteLayoutProps {
  title?: string;
  children: ReactNode;
}

export default function SiteLayout({ title, children }: SiteLayoutProps) {
  return (
    <>
      {title ? <Head title={title} /> : <Head />}
      <div className="min-h-screen bg-background text-foreground antialiased" style={FONTE}>
        <SiteHeader />
        <main>{children}</main>
        <SiteFooter />
      </div>
    </>
  );
}
