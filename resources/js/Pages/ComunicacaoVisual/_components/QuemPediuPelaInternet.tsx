/** Quem fez o pedido pela internet (UC-CVPED-04): nome, telefone e recado à vista, e o cadastro em um toque. */
import { useState } from 'react';
import { MessageCircle, Phone, UserCheck, UserPlus } from 'lucide-react';

import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { linkWhatsApp } from '@/Lib/whatsapp';
import QuickAddCustomerSheet from '@/Pages/Sells/_components/QuickAddCustomerSheet';

interface Cliente { id: number; nome: string; celular: string | null }
export interface QuemPediu { nome: string; telefone: string; recado: string | null; ja_cliente: Cliente | null }

export function QuemPediuPelaInternet({ quem, numero, empresa, semCliente, usar }: { quem: QuemPediu; numero: string; empresa: string; semCliente: boolean; usar: (c: Cliente) => void }) {
  const [cadastrando, setCadastrando] = useState(false);
  const ja = quem.ja_cliente;
  return (
    <Stack gap={2} data-contract="quem-pediu" className="rounded-md border border-primary/30 bg-primary/5 p-3 text-sm">
      <p><span className="font-medium">{quem.nome}</span> pediu pela internet. Telefone {quem.telefone}.</p>
      {quem.recado && <p className="whitespace-pre-wrap">Recado: {quem.recado}</p>}
      <Inline wrap gap={2}>
        <Button type="button" size="sm" variant="outline" asChild><a href={`tel:${quem.telefone.replace(/[^\d+]/g, '')}`}><Phone className="mr-1 h-4 w-4" aria-hidden="true" /> Ligar</a></Button>
        <Button type="button" size="sm" variant="outline" asChild>
          <a href={linkWhatsApp(quem.telefone, `Olá, ${quem.nome}! Aqui é da ${empresa}, sobre o seu pedido ${numero}.`)} target="_blank" rel="noopener noreferrer"><MessageCircle className="mr-1 h-4 w-4" aria-hidden="true" /> WhatsApp</a>
        </Button>
        {semCliente && ja && <Button type="button" size="sm" onClick={() => usar(ja)}><UserCheck className="mr-1 h-4 w-4" aria-hidden="true" /> Usar o cadastro de {ja.nome}</Button>}
        {semCliente && <Button type="button" size="sm" variant={ja ? 'ghost' : 'default'} onClick={() => setCadastrando(true)}><UserPlus className="mr-1 h-4 w-4" aria-hidden="true" /> Cadastrar como cliente</Button>}
      </Inline>
      <QuickAddCustomerSheet open={cadastrando} onClose={() => setCadastrando(false)} prefillName={quem.nome} prefillMobile={quem.telefone}
        onCreated={(c) => usar({ id: c.id, nome: c.text, celular: c.mobile ?? null })} />
    </Stack>
  );
}
