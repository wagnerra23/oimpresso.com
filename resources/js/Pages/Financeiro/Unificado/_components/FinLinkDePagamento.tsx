// Link para o cliente pagar esta parcela por Pix ou boleto (chave `link_de_pagamento`, UC-VLOJ-376 a 378). O banco avisa e a baixa entra sozinha.
import { useState } from 'react';
import { Link2 } from 'lucide-react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { enviarJson } from '@/Lib/enviarJson';
import MensagemPronta from '@/Pages/Loja/_shared/MensagemPronta';

interface Link { url: string; expira_em: string; mensagem: string; celular: string | null }

export default function FinLinkDePagamento({ titulo }: { titulo: { id: number; contraparte: string } }) {
  const [link, setLink] = useState<Link | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const gerar = async () => {
    setOcupado(true);
    const r = await enviarJson<Link>(`/financeiro/unificado/${titulo.id}/link-pagamento`, {});
    setOcupado(false);
    if (r.ok) setLink(r.dados); else setErro(Object.values(r.erros)[0] ?? '');
  };
  return (
    <>
      <Button variant="outline" size="sm" className="fin-foot-icon-btn" disabled={ocupado} title="Link para o cliente pagar por Pix ou boleto" onClick={() => void gerar()}>
        <Link2 className="h-4 w-4" aria-hidden="true" />
        <span className="ml-1">Link para pagar</span>
      </Button>
      <Dialog open={link !== null || erro !== ''} onOpenChange={(a) => { if (!a) { setLink(null); setErro(''); } }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Link para {titulo.contraparte} pagar</DialogTitle>
            <DialogDescription>{link ? `Vale até ${link.expira_em.slice(0, 10).split('-').reverse().join('/')}. Um link novo encerra o anterior.` : 'O link não foi gerado.'}</DialogDescription>
          </DialogHeader>
          {link && <MensagemPronta texto={link.mensagem} celular={link.celular} />}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </DialogContent>
      </Dialog>
    </>
  );
}
