// @memcofre
//   tela: /meus-direitos/planos/{id}/documentos/{modelo} · /meus-direitos/documentos/{id}
//   module: Direitos
//   stories: US-DIREITOS-004 (UC-DRDOC-01..03)
//   permissao: direitos.access + pacotes direitos_module e linhacuidado_module · plano no alcance do LinhaCuidado
//
// Gerador de documentos (ADR 0461). Duas colunas por campo: à esquerda o campo, já com o que o sistema sabe;
// à direita "como preencher", com o exemplo CERTO e o ERRADO lado a lado. No fim, o que anexar e onde
// entregar. O formulário já vem com o que o cadastro do paciente tem (nome, CPF, nascimento, município, queixa e
// remédios em uso). Gerado, mostra o texto final (com o aviso educativo) para imprimir ou baixar em PDF;
// corrigir é gerar de novo.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Check, FileDown, Printer, X } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { quandoBR, type CampoModelo, type ModeloDocumento } from './_components/tipos';

interface Props {
  plano: { id: number; paciente: string };
  modelo: ModeloDocumento;
  valores: Record<string, string>;
  pedidos: { id: number; rotulo: string }[];
  gerado: { id: number; texto: string; em: string | null } | null;
  aviso: string;
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const SEM_PEDIDO = 'nenhum';

function ComoPreencher({ campo }: { campo: CampoModelo }) {
  return (
    <Stack gap={2} className="rounded-md bg-muted p-3 text-sm">
      <p>{campo.como_preencher}</p>
      <Grid fit="sm" gap={2}>
        <div className="rounded-md border border-border bg-background p-2">
          <Inline gap={1} align="center" asChild><p className="text-xs font-semibold text-success"><Check className="size-3" aria-hidden /> Certo</p></Inline>
          <p className="whitespace-pre-line">{campo.certo}</p>
        </div>
        <div className="rounded-md border border-border bg-background p-2">
          <Inline gap={1} align="center" asChild><p className="text-xs font-semibold text-destructive"><X className="size-3" aria-hidden /> Errado</p></Inline>
          <p className="whitespace-pre-line">{campo.errado}</p>
        </div>
      </Grid>
    </Stack>
  );
}

function Formulario({ plano, modelo, valores, pedidos }: Pick<Props, 'plano' | 'modelo' | 'valores' | 'pedidos'>) {
  const form = useForm<{ campos: Record<string, string>; pedido_id: string }>({
    campos: Object.fromEntries(modelo.campos.map((c) => [c.chave, valores[c.chave] ?? ''])),
    pedido_id: SEM_PEDIDO,
  });
  const erros = form.errors as Record<string, string | undefined>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, pedido_id: d.pedido_id === SEM_PEDIDO ? '' : d.pedido_id }));
    form.post(`/meus-direitos/planos/${plano.id}/documentos/${modelo.chave}`, { preserveScroll: true });
  };
  const muda = (chave: string, v: string) => form.setData('campos', { ...form.data.campos, [chave]: v });

  return (
    <form onSubmit={enviar} data-contract="formulario">
      <Stack gap={4}>
        {modelo.campos.map((c) => {
          const id = `doc-${c.chave}`;
          return (
            <Grid key={c.chave} min="lg" gap={4} className="border-b border-border pb-4">
              <Stack gap={1}>
                <Label htmlFor={id}>{c.rotulo}{c.obrigatorio ? ' *' : ''}</Label>
                {c.tipo === 'textarea' ? (
                  <Textarea id={id} rows={5} value={form.data.campos[c.chave]} onChange={(e) => muda(c.chave, e.target.value)} />
                ) : (
                  <Input id={id} value={form.data.campos[c.chave]} onChange={(e) => muda(c.chave, e.target.value)} />
                )}
                {erros[`campos.${c.chave}`] && <p className="text-xs text-destructive">{erros[`campos.${c.chave}`]}</p>}
              </Stack>
              <ComoPreencher campo={c} />
            </Grid>
          );
        })}
        {pedidos.length > 0 && (
          <Stack gap={1} className="max-w-md">
            <Label htmlFor="doc-pedido">Ligar a um pedido do dossiê (opcional)</Label>
            <Select value={form.data.pedido_id} onValueChange={(v) => form.setData('pedido_id', v)}>
              <SelectTrigger id="doc-pedido"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value={SEM_PEDIDO}>Nenhum</SelectItem>
                {pedidos.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
            {erros.pedido_id && <p className="text-xs text-destructive">{erros.pedido_id}</p>}
          </Stack>
        )}
        <Inline justify="end">
          <Button type="submit" disabled={form.processing}>Gerar documento</Button>
        </Inline>
      </Stack>
    </form>
  );
}

export default function Documento({ plano, modelo, valores, pedidos, gerado, aviso }: Props) {
  const [refazer, setRefazer] = useState(false);
  const mostrarTexto = gerado !== null && !refazer;

  return (
    <div data-screen-label="Gerador de documentos">
      <div data-contract="cabecalho" className="print:hidden">
        <PageHeader
          title={modelo.titulo}
          subtitle={`${plano.paciente} · ${modelo.para_que}`}
          actions={<Button asChild variant="ghost"><Link href={`/meus-direitos/planos/${plano.id}`}><ArrowLeft className="size-4" aria-hidden /> Dossiê</Link></Button>}
        />
      </div>
      <Stack gap={4} className="p-4">
        <p role="note" className="rounded-md border border-border bg-muted p-3 text-sm text-muted-foreground print:hidden">{aviso}</p>
        {mostrarTexto ? (
          <section data-contract="gerado" className={CARTAO}>
            <Inline gap={2} align="center" justify="between" className="print:hidden">
              <span className="text-sm text-muted-foreground">Gerado em {gerado.em ? quandoBR(gerado.em) : '—'}. Confira, imprima e assine.</span>
              <Inline gap={2}>
                <Button variant="outline" onClick={() => setRefazer(true)}>Gerar de novo</Button>
                <Button asChild variant="outline"><a href={`/meus-direitos/documentos/${gerado.id}/pdf`} data-contract="baixar-pdf"><FileDown className="size-4" aria-hidden /> Baixar PDF</a></Button>
                <Button onClick={() => window.print()}><Printer className="size-4" aria-hidden /> Imprimir</Button>
              </Inline>
            </Inline>
            <pre className="mt-4 whitespace-pre-wrap font-sans text-sm leading-relaxed">{gerado.texto}</pre>
          </section>
        ) : (
          <section className={CARTAO}>
            <Formulario plano={plano} modelo={modelo} valores={valores} pedidos={pedidos} />
          </section>
        )}
        <Grid fit="sm" gap={4} className="print:hidden" data-contract="entrega">
          <div className={CARTAO}>
            <h2 className={ROTULO}>Quem assina</h2>
            <p className="mt-1 text-sm">{modelo.quem_assina}</p>
          </div>
          <div className={CARTAO}>
            <h2 className={ROTULO}>O que anexar</h2>
            <ul className="mt-1 list-disc pl-5 text-sm">{modelo.anexos.map((a) => <li key={a}>{a}</li>)}</ul>
          </div>
          <div className={CARTAO}>
            <h2 className={ROTULO}>Onde entregar</h2>
            <p className="mt-1 text-sm">{modelo.onde_entregar}</p>
          </div>
        </Grid>
      </Stack>
    </div>
  );
}

Documento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
