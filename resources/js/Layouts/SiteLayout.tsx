import { Head, usePage } from '@inertiajs/react';
import { useEffect, useRef, type ReactNode } from 'react';
import ConsentBanner from '@/Components/shared/ConsentBanner';
import SiteHeader from '@/Components/Site/SiteHeader';
import SiteFooter from '@/Components/Site/SiteFooter';
import type { ConsentSnapshot } from '@/Lib/consent';

// A família do produto (já carregada no app.tsx). O token `--font-sans` do Tailwind é a do sistema.
const FONTE = { fontFamily: '"IBM Plex Sans", ui-sans-serif, system-ui, sans-serif' };

interface SiteLayoutProps {
  title?: string;
  children: ReactNode;
}

// O aviso só aparece quando a rota pública diz que há rastreio configurado (prop `rastreio`).
// Quem escolhe os códigos é o servidor, pelo cookie: aceitou agora, a página recarrega para recebê-los.
function AvisoDeCookies() {
  const { rastreio, consent } = usePage<{ rastreio?: boolean; consent?: ConsentSnapshot }>().props;
  const esperava = useRef(false);

  useEffect(() => {
    if (!rastreio || !consent) return;
    if (consent.needs_banner) {
      esperava.current = true;
    } else if (esperava.current) {
      esperava.current = false;
      if (consent.analytics_accepted || consent.marketing_accepted) window.location.reload();
    }
  }, [rastreio, consent]);

  return rastreio ? <ConsentBanner /> : null;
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
      <AvisoDeCookies />
    </>
  );
}
