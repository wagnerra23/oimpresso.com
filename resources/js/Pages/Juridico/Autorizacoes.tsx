// @memcofre
//   tela: /juridico/autorizacoes
//   module: Juridico
//   stories: US-JURIDICO-002 (UC-JURA-01..05), US-JURIDICO-007 (pedido de aviso · UC-JURC-11)
//   permissao: juridico.autorizar + plano no alcance do LinhaCuidado
//
// Registro da escolha do associado (PT-01 · ADR 0461 · LGPD art. 7º I e art. 8º §5º). A equipe registra o
// advogado que o ASSOCIADO escolheu, o que ele libera e como manifestou; e revoga quando ele pedir — o acesso
// do advogado cai na hora. Os advogados aparecem em ordem alfabética, só com nome e OAB: sem nota, destaque,
// preço ou sugestão (Lei 8.906/94 art. 1º II, Provimento 205/2021, TED OAB/SP 2025).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ShieldCheck, ShieldOff } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Switch } from '@/Components/ui/switch';
import { fmtDataBr } from '@/Lib/datetime-br';
import { ROTULO_ESCOPO_CURTO, type AdvogadoDoCadastro, type Opcao, type PlanoParaAutorizar } from './_components/tipos';

interface Props {
  aviso: string;
  finalidade: string;
  escopos: Opcao[];
  meios: Opcao[];
  tipos: Opcao[];
  advogados: AdvogadoDoCadastro[];
  planos: PlanoParaAutorizar[];
}

interface FormAutorizacao {
  plano_id: number;
  advogado_id: string;
  escopo: string[];
  meio: string;
  tipo: string;
  confirmo: boolean;
}

function RegistrarAutorizacao({ plano, props, onClose }: { plano: PlanoParaAutorizar; props: Props; onClose: () => void }) {
  const form = useForm<FormAutorizacao>({ plano_id: plano.plano_id, advogado_id: '', escopo: [], meio: '', tipo: 'outro', confirmo: false });
  const erros = form.errors as Record<string, string | undefined>;
  const alternar = (valor: string, marcado: boolean) =>
    form.setData('escopo', marcado ? [...form.data.escopo, valor] : form.data.escopo.filter((e) => e !== valor));
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/juridico/autorizacoes', { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Autorização de {plano.associado}</SheetTitle>
          <SheetDescription>Registre o que o próprio associado escolheu. Ele pode revogar quando quiser, ou baixar o dossiê e levar a outro advogado ou à Defensoria.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4 pb-4" asChild>
          <form onSubmit={enviar}>
            <Stack gap={1}>
              <Label htmlFor="jr-adv">Advogado escolhido pelo associado</Label>
              <Select value={form.data.advogado_id} onValueChange={(v) => form.setData('advogado_id', v)}>
                <SelectTrigger id="jr-adv"><SelectValue placeholder="Escolha da lista (ordem alfabética)" /></SelectTrigger>
                <SelectContent>
                  {props.advogados.map((a) => <SelectItem key={a.id} value={String(a.id)}>{a.nome} · {a.oab}</SelectItem>)}
                </SelectContent>
              </Select>
              {erros.advogado_id && <p className="text-xs text-destructive">{erros.advogado_id}</p>}
            </Stack>
            <Stack gap={2} role="group" aria-label="O que o advogado pode ver">
              <span className="text-sm font-medium">O que o advogado pode ver</span>
              {props.escopos.map((e) => (
                <Inline key={e.valor} gap={2} align="center">
                  <Checkbox id={`jr-esc-${e.valor}`} checked={form.data.escopo.includes(e.valor)} onCheckedChange={(v) => alternar(e.valor, v === true)} />
                  <Label htmlFor={`jr-esc-${e.valor}`}>{e.rotulo}</Label>
                </Inline>
              ))}
              {erros.escopo && <p className="text-xs text-destructive">{erros.escopo}</p>}
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="jr-meio">Como o associado autorizou</Label>
              <Select value={form.data.meio} onValueChange={(v) => form.setData('meio', v)}>
                <SelectTrigger id="jr-meio"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{props.meios.map((m) => <SelectItem key={m.valor} value={m.valor}>{m.rotulo}</SelectItem>)}</SelectContent>
              </Select>
              {erros.meio && <p className="text-xs text-destructive">{erros.meio}</p>}
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="jr-tipo-caso">Para quê (tipo do caso)</Label>
              <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                <SelectTrigger id="jr-tipo-caso"><SelectValue /></SelectTrigger>
                <SelectContent>{props.tipos.map((t) => <SelectItem key={t.valor} value={t.valor}>{t.rotulo}</SelectItem>)}</SelectContent>
              </Select>
            </Stack>
            <p className="text-xs text-muted-foreground">Finalidade registrada: {props.finalidade}</p>
            <Stack gap={1}>
              <Inline gap={2} align="center">
                <Checkbox id="jr-confirmo" checked={form.data.confirmo} onCheckedChange={(v) => form.setData('confirmo', v === true)} />
                <Label htmlFor="jr-confirmo">Confirmo que a escolha do advogado e a autorização são do próprio associado.</Label>
              </Inline>
              {erros.confirmo && <p className="text-xs text-destructive">{erros.confirmo}</p>}
            </Stack>
            <Inline justify="end">
              <Button type="submit" disabled={form.processing || form.data.advogado_id === '' || form.data.escopo.length === 0 || !form.data.confirmo}>
                <ShieldCheck className="size-4" aria-hidden /> Registrar autorização
              </Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

/** US-JURIDICO-007: o associado pediu (ou cancelou) o aviso de prazo pelo WhatsApp. A equipe registra o pedido dele. */
function PedidoDeAvisos({ id, pediu }: { id: number; pediu: boolean }) {
  return (
    <Inline gap={2} align="center">
      <Switch
        id={`jr-avisos-${id}`}
        checked={pediu}
        onCheckedChange={(v) => router.patch(`/juridico/autorizacoes/${id}/avisos`, { avisos_whatsapp: v === true }, { preserveScroll: true })}
      />
      <Label htmlFor={`jr-avisos-${id}`} className="text-xs">A associada pediu avisos de prazo</Label>
    </Inline>
  );
}

function Revogar({ id }: { id: number }) {
  const [motivo, setMotivo] = useState('');
  const [aberto, setAberto] = useState(false);
  if (!aberto) {
    return (
      <Button size="sm" variant="outline" onClick={() => setAberto(true)}>
        <ShieldOff className="size-4" aria-hidden /> Revogar
      </Button>
    );
  }
  return (
    <Inline gap={2} align="center" wrap>
      <Input aria-label="Motivo (opcional)" placeholder="Motivo (opcional)" className="max-w-xs" value={motivo} onChange={(e) => setMotivo(e.target.value)} />
      <Button size="sm" variant="destructive" onClick={() => router.post(`/juridico/autorizacoes/${id}/revogar`, { motivo }, { preserveScroll: true })}>
        Confirmar revogação
      </Button>
      <Button size="sm" variant="ghost" onClick={() => setAberto(false)}>Cancelar</Button>
    </Inline>
  );
}

export default function JuridicoAutorizacoes(props: Props) {
  const [q, setQ] = useState('');
  const [registrando, setRegistrando] = useState<PlanoParaAutorizar | null>(null);
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? props.planos : props.planos.filter((p) => p.associado.toLocaleLowerCase('pt-BR').includes(termo));

  const colunas: ColumnDef<PlanoParaAutorizar, unknown>[] = [
    {
      id: 'associado',
      accessorFn: (p) => p.associado,
      header: 'Associado',
      cell: ({ row: { original: p } }) => (
        <>
          <span className="block font-medium">{p.associado}</span>
          <span className="block text-xs text-muted-foreground">{p.titulo}</span>
        </>
      ),
    },
    {
      id: 'autorizacoes',
      accessorFn: (p) => p.autorizacoes.length,
      header: 'Autorizações',
      cell: ({ row: { original: p } }) =>
        p.autorizacoes.length === 0 ? (
          <span className="text-sm text-muted-foreground">Nenhuma autorização.</span>
        ) : (
          <ul className="text-sm">
            {p.autorizacoes.map((a) => (
              <li key={a.id}>
                <Inline gap={2} align="center" justify="between" wrap>
                  <span>
                    {a.advogado} · {a.oab} · {a.escopo.map((e) => ROTULO_ESCOPO_CURTO[e] ?? e).join(', ')} · desde {fmtDataBr(a.concedida_em)}{' '}
                    {a.revogada_em ? <Badge variant="neutral">revogada em {fmtDataBr(a.revogada_em)}</Badge> : <Badge variant="success">ativa</Badge>}
                  </span>
                  {!a.revogada_em && (
                    <Inline gap={3} align="center" wrap>
                      <PedidoDeAvisos id={a.id} pediu={a.avisos_whatsapp === true} />
                      <Revogar id={a.id} />
                    </Inline>
                  )}
                </Inline>
              </li>
            ))}
          </ul>
        ),
    },
    {
      id: 'acao',
      accessorFn: (p) => p.plano_id,
      header: '',
      cell: ({ row: { original: p } }) => (
        <Button size="sm" onClick={() => setRegistrando(p)} disabled={props.advogados.length === 0}>Registrar autorização</Button>
      ),
    },
  ];

  return (
    <div data-screen-label="Jurídico · autorizações">
      <div data-contract="cabecalho">
        <PageHeader title="Autorizações ao advogado" subtitle="Registre a escolha que o associado fez e revogue quando ele pedir" />
      </div>
      <Stack gap={4} className="p-4">
        <p data-contract="aviso-oab" className="text-xs text-muted-foreground">{props.aviso}</p>
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar associado" placeholder="Nome do associado" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<PlanoParaAutorizar>
            columns={colunas}
            data={lista}
            caption="Planos de cuidado e autorizações ao advogado"
            rowKey={(p) => p.plano_id}
            emptyMessage={termo ? `Nenhum associado com "${q}".` : 'Nenhum plano de cuidado no seu alcance. A autorização é registrada no plano de cuidado do associado (LinhaCuidado).'}
          />
        </div>
        {props.advogados.length === 0 && (
          <p className="text-sm text-muted-foreground">Nenhum advogado com perfil OAB nesta associação ainda. O advogado completa o perfil ao abrir o módulo Jurídico.</p>
        )}
      </Stack>
      {registrando && <RegistrarAutorizacao plano={registrando} props={props} onClose={() => setRegistrando(null)} />}
    </div>
  );
}

JuridicoAutorizacoes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
