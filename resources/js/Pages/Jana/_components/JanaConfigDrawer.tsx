// JanaConfigDrawer — "Configurar a Jana", no cabeçalho das telas da área (Conversa antiga, Alertas, Ações, Memória).
//
// Âncora: `prototipo-ui/cowork/Wagner/jana-merge.jsx` §`JmConfigDrawer` (âncora de símbolo).
//
// DIVERGÊNCIA DELIBERADA: o protótipo promete brief diário com hora, áudio e retenção, que o servidor
// não cumpre. Aqui só há atalho para o dono real de cada coisa, e a trava de aprovação.
// A seção "Análises no painel" saiu em 2026-12-31 com o Painel: as análises que ela escondia não existem mais.

import { Link } from '@inertiajs/react';

import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from '@/Components/ui/sheet';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

function Secao({ titulo, children }: { titulo: string; children: React.ReactNode }) {
  return (
    <Stack gap={3} asChild>
      <section>
        <h3 className="text-xs font-semibold uppercase tracking-widest text-muted-foreground">{titulo}</h3>
        {children}
      </section>
    </Stack>
  );
}

/** Linha rótulo+descrição à esquerda, controle à direita — o `jm-cfg-row`. */
function Linha({
  titulo,
  sub,
  htmlFor,
  children,
}: {
  titulo: React.ReactNode;
  sub: React.ReactNode;
  htmlFor?: string;
  children: React.ReactNode;
}) {
  return (
    <Inline gap={4} justify="between" align="start">
      <Stack gap={1}>
        {/* `shadcn` e não o default `cowork`: aqui o rótulo é o texto PRIMÁRIO
            da linha (o `.cw-label` é 11.5px dim, feito pra rotular um valor). */}
        <Label htmlFor={htmlFor} variant="shadcn">
          {titulo}
        </Label>
        <span className="text-xs leading-relaxed text-muted-foreground">{sub}</span>
      </Stack>
      {children}
    </Inline>
  );
}

export default function JanaConfigDrawer({
  open,
  onClose,
}: {
  open: boolean;
  onClose: () => void;
}) {
  return (
    <Sheet open={open} onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent side="right" className="w-full gap-0 overflow-y-auto sm:max-w-[520px]">
        <SheetHeader className="gap-1.5 border-b p-5">
          <SheetTitle className="text-base">Configurar a Jana</SheetTitle>
          <SheetDescription>Quando ela te procura, e até onde ela pode agir</SheetDescription>
        </SheetHeader>

        <Stack gap={6} className="grow p-5">
          <Secao titulo="Avisos e brief diário">
            <Linha
              titulo="Quando a Jana te procura"
              sub="Canais, horário de silêncio e quando ela avisa sobre uma meta ficam na tela de alertas — valem pra empresa toda, não só pra este navegador."
            >
              <Link href="/ia/alertas/config">
                <Button variant="outline" size="sm">
                  Abrir alertas
                </Button>
              </Link>
            </Linha>
          </Secao>

          <Secao titulo="Memória e privacidade">
            <Linha
              titulo="Fatos que a Jana lembra"
              sub="Tudo o que ela guardou sobre o seu negócio, com origem e data. Você revisa e remove item a item."
            >
              <Link href="/ia/memoria">
                <Button variant="outline" size="sm">
                  Ver fatos
                </Button>
              </Link>
            </Linha>
          </Secao>

          <Secao titulo="Até onde ela age">
            {/* `disabled` em vez do switch "fixo" do protótipo: um controle que
                parece clicável e não reage é pior que um que se declara travado. */}
            <Linha
              titulo="Aprovação obrigatória"
              sub="Toda ação passa por você antes de sair. Não pode ser desligado."
              htmlFor="jana-cfg-hitl"
            >
              <Switch id="jana-cfg-hitl" variant="cowork" checked disabled aria-readonly="true" />
            </Linha>
            <p className="rounded-md border border-border bg-muted/40 p-3 text-xs leading-relaxed text-muted-foreground">
              A Jana só lê e escreve dentro da empresa desta sessão. É regra de isolamento, sem
              exceção.
            </p>
          </Secao>

          <Secao titulo="Plano">
            <Linha
              titulo="Jana Pro"
              sub="Brief diário e ações sugeridas fazem parte do Pro. Conversa, memória e metas estão nos dois planos."
            >
              <Link href="/ia/pro">
                <Button variant="outline" size="sm">
                  Conhecer
                </Button>
              </Link>
            </Linha>
          </Secao>
        </Stack>

        <SheetFooter className="flex-row justify-end gap-2 border-t p-4">
          <Button variant="ghost" onClick={onClose}>
            Fechar
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
