// @memcofre
//   tela: /producao/postos
//   module: Producao
//   stories: playbook Produção thread 03 + E03 (UC-PCV-33)
//   permissao: producao.access · custo-hora da pessoa só com producao.desempenho.ver
//
// Cadastros do PCP: postos e máquinas (com os motivos de pausa e de refugo de cada posto),
// veículos, ferramentas com QR e custo-hora da pessoa. Não há vista própria no protótipo
// (`pcv-roteiros` é a âncora da thread); a forma segue as classes `pcv-*` do mesmo bundle e o
// celular `Mobile Producao.dc.html` A4/A5/I7 para o que é motivo, veículo e ferramenta.
// Onda E (2026-12-14): a ferramenta se corrige e se desativa na própria lista (PUT /producao/ferramentas/{id} já existia
// sem tela, UC-PCPOS-01); o custo-hora mostra o erro do servidor e fica ocupado ao salvar (UC-PCPOS-02); listas vazias
// dizem o que fazer e a carga que falha vira estado de erro (UC-PCPOS-03).
import '../../../../../../../resources/css/cowork-producao-bundle.css';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Pencil, Plus } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';
import ErroAoCarregar from '../_components/ErroAoCarregar';
import { useFalhaDoDeferido } from '../_lib/falhaDoDeferido';
import ProducaoAbas from '../_components/ProducaoAbas';
import EditorPosto, { type Pessoa, type Posto } from './_components/EditorPosto';
import CustoPessoa, { type Colaborador } from './_components/CustoPessoa';

interface Ferramenta { id: number; codigo_qr: string; nome: string; ativo: boolean }
interface Props {
  motivos_padrao: Record<'pausa' | 'refugo', string[]>;
  pode_ver_custo_pessoa: boolean;
  pode_definir_operadores: boolean;
  usuarios?: Pessoa[];
  postos?: Posto[]; ferramentas?: Ferramenta[]; colaboradores?: Colaborador[];
}

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const brl = (v: string | null) => (v === null ? '—' : BRL.format(Number(v)));

function Bloco({ titulo, nota, acao, children }: { titulo: string; nota: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <Card><Stack gap={3} asChild><CardContent className="p-4">
      <Inline gap={3} align="start" wrap><div className="min-w-0 flex-1"><h2 className="pcv-h2">{titulo}</h2><p className="pcv-help">{nota}</p></div>{acao}</Inline>
      {children}
    </CardContent></Stack></Card>
  );
}

function ListaPostos({ postos, onEditar, vazio }: { postos: Posto[]; onEditar: (p: Posto) => void; vazio: string }) {
  if (postos.length === 0) return <p className="pcv-help">{vazio}</p>;
  return (
    <Stack gap={2} asChild><ul>
      {postos.map((p) => (
        <Inline key={p.id} gap={3} wrap asChild><li className="rounded-lg border border-border p-3" data-contract="producao-posto">
          <div className="min-w-0 flex-1"><b className="text-sm">{p.nome}</b>
            <span className="pcv-help block">{[p.setor, p.veiculo ? p.placa : null, p.tipo_custo === 'maquina' ? 'custo da máquina' : 'custo da pessoa'].filter(Boolean).join(' · ')}</span>
            {!p.veiculo && <span className="pcv-help block" data-contract="producao-posto-operadores-lista">Operadores: {p.operadores.map((o) => o.nome).join(', ') || 'qualquer pessoa da Produção'}</span>}
            {!p.veiculo && <span className="pcv-help block">Pausa: {p.motivos.pausa.join(', ') || '—'} · Refugo: {p.motivos.refugo.join(', ') || '—'}</span>}</div>
          <span className="mono text-sm">{brl(p.custo_hora)}/h{p.veiculo && p.custo_km ? ` · ${brl(p.custo_km)}/km` : ''}</span>
          {!p.ativo && <Badge variant="outline">Inativo</Badge>}
          <Button size="sm" variant="ghost" onClick={() => onEditar(p)} aria-label={`Editar ${p.nome}`}><Pencil className="size-3.5" aria-hidden="true" /></Button>
        </li></Inline>
      ))}
    </ul></Stack>
  );
}

const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive" role="alert">{msg}</p> : null);

// UC-PCPOS-01: corrigir o código ou o nome e desativar a ferramenta que saiu de uso (o histórico de saída fica).
function FerramentaLinha({ f }: { f: Ferramenta }) {
  const [editando, setEditando] = useState(false);
  const form = useForm({ codigo_qr: f.codigo_qr, nome: f.nome, ativo: f.ativo });
  if (!editando) {
    return (
      <Inline gap={3} wrap asChild><li className="rounded-lg border border-border p-2" data-contract="producao-ferramenta">
        <span className="min-w-0 flex-1 text-sm"><span className="mono">{f.codigo_qr}</span> · {f.nome}</span>
        {!f.ativo && <Badge variant="outline">Inativa</Badge>}
        <Button size="sm" variant="ghost" onClick={() => setEditando(true)} aria-label={`Editar a ferramenta ${f.nome}`}><Pencil className="size-3.5" aria-hidden="true" /></Button>
      </li></Inline>
    );
  }
  // 'errors': com erro a linha segue em edição e mostra a mensagem; sem isso a página era refeita e o erro sumia.
  const salvar = () => form.put(`/producao/ferramentas/${f.id}`, { preserveScroll: true, preserveState: 'errors', onSuccess: () => setEditando(false) });
  return (
    <li className="rounded-lg border border-border p-2" data-contract="producao-ferramenta-editor">
      <Inline gap={2} align="start" wrap asChild><form onSubmit={(e) => { e.preventDefault(); salvar(); }} aria-label={`Editar a ferramenta ${f.nome}`}>
        <div><Input aria-label="Código QR" value={form.data.codigo_qr} onChange={(e) => form.setData('codigo_qr', e.target.value)} /><Erro msg={form.errors.codigo_qr} /></div>
        <div className="w-64 max-w-full"><Input aria-label="Nome da ferramenta" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} /><Erro msg={form.errors.nome} /></div>
        <Inline gap={2} asChild><label htmlFor={`ferr-ativo-${f.id}`} className="min-h-9 text-sm">
          <Switch id={`ferr-ativo-${f.id}`} checked={form.data.ativo} onCheckedChange={(v) => form.setData('ativo', v)} /> Em uso
        </label></Inline>
        <Button type="submit" size="sm" disabled={form.processing}>Salvar</Button>
        <Button type="button" size="sm" variant="ghost" onClick={() => { form.reset(); form.clearErrors(); setEditando(false); }}>Cancelar</Button>
      </form></Inline>
    </li>
  );
}

function Ferramentas({ itens }: { itens: Ferramenta[] }) {
  const form = useForm({ codigo_qr: '', nome: '' });
  return (
    <Bloco titulo="Ferramentas" nota="Cada ferramenta tem um código QR para sair e voltar com a equipe de campo.">
      <Inline gap={2} align="start" wrap asChild><form onSubmit={(e) => { e.preventDefault(); form.post('/producao/ferramentas', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
        <div><Input aria-label="Código QR" placeholder="Código QR" value={form.data.codigo_qr} onChange={(e) => form.setData('codigo_qr', e.target.value)} />
          <Erro msg={form.errors.codigo_qr} /></div>
        <div className="w-64 max-w-full"><Input aria-label="Nome da ferramenta" placeholder="Furadeira de impacto" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} />
          <Erro msg={form.errors.nome} /></div>
        <Button type="submit" variant="outline" disabled={form.processing}><Plus className="size-3.5" aria-hidden="true" /> Adicionar</Button>
      </form></Inline>
      {itens.length
        ? <Stack gap={2} asChild><ul>{itens.map((f) => <FerramentaLinha key={f.id} f={f} />)}</ul></Stack>
        : <p className="pcv-help">Nenhuma ferramenta cadastrada. Use o código impresso na etiqueta da ferramenta.</p>}
    </Bloco>
  );
}

// A largura dos campos vai num <div> em volta: o .cw-input (cowork-fields.css) fica fora de @layer
// e põe width:100%, que vence o w-28/w-64 do Tailwind no próprio <Input> (§5 2026-10-14).
// UC-PCPOS-02: o erro de validação do servidor (valor fora da faixa, texto) aparece na linha da pessoa.
function Conteudo({ postos, ferramentas, colaboradores, usuarios, podeVerCusto, podeDefinirOperadores }: {
  postos: Posto[]; ferramentas: Ferramenta[]; colaboradores: Colaborador[]; usuarios: Pessoa[]; podeVerCusto: boolean; podeDefinirOperadores: boolean;
}) {
  const [editando, setEditando] = useState<Posto | 'posto' | 'veiculo' | null>(null);
  return (
    <div className="pcv-body">
      <Bloco titulo="Postos e máquinas" nota="Capacidade e custo-hora são da sua empresa. Os motivos de pausa e de refugo do posto são a lista que o operador vê no celular."
        acao={<Button size="sm" variant="outline" onClick={() => setEditando('posto')}><Plus className="size-3.5" aria-hidden="true" /> Novo posto</Button>}>
        <ListaPostos postos={postos.filter((p) => !p.veiculo)} onEditar={setEditando}
          vazio="Nenhum posto ainda. Cadastre as máquinas e bancadas da fábrica: o roteiro e o quadro usam esta lista." />
      </Bloco>
      <Bloco titulo="Veículos" nota="Veículo é posto de máquina: entra no custo da OS por hora e por km."
        acao={<Button size="sm" variant="outline" onClick={() => setEditando('veiculo')}><Plus className="size-3.5" aria-hidden="true" /> Novo veículo</Button>}>
        <ListaPostos postos={postos.filter((p) => p.veiculo)} onEditar={setEditando} vazio="Nenhum veículo cadastrado." />
      </Bloco>
      <Ferramentas itens={ferramentas} />
      {podeVerCusto && (
        <Bloco titulo="Custo-hora da pessoa" nota="Usado no custo real das etapas manuais. Só quem vê o desempenho da equipe vê e altera este valor.">
          {colaboradores.length
            ? <Stack gap={2} asChild><ul>{colaboradores.map((c) => <CustoPessoa key={c.id} c={c} />)}</ul></Stack>
            : <p className="pcv-help">Nenhuma pessoa na empresa.</p>}
        </Bloco>
      )}
      {editando && <EditorPosto posto={typeof editando === 'string' ? null : editando} veiculo={editando === 'veiculo' || (typeof editando !== 'string' && editando.veiculo)}
        usuarios={usuarios} podeDefinirOperadores={podeDefinirOperadores} onClose={() => setEditando(null)} />}
    </div>
  );
}

export default function PostosIndex({ pode_ver_custo_pessoa, pode_definir_operadores, postos, ferramentas, colaboradores, usuarios }: Props) {
  const { falhou, tentarDeNovo } = useFalhaDoDeferido(['postos', 'ferramentas', 'colaboradores', 'usuarios'], postos === undefined); // UC-PCPOS-03
  return (
    <div className="pcv-root" data-screen-label="Produção · Postos e cadastros">
      <div className="pcv-ph"><PageHeader title="Produção" suffix=" · Postos e cadastros" below={<ProducaoAbas ativa="/producao/postos" />} /></div>
      <Deferred data={['postos', 'ferramentas', 'colaboradores', 'usuarios']} fallback={falhou
        ? <ErroAoCarregar titulo="Não foi possível carregar os cadastros" tentarDeNovo={tentarDeNovo} />
        : <div className="pcv-body"><Skeleton className="h-64 w-full" /></div>}>
        <Conteudo postos={postos ?? []} ferramentas={ferramentas ?? []} colaboradores={colaboradores ?? []}
          usuarios={usuarios ?? []} podeVerCusto={pode_ver_custo_pessoa} podeDefinirOperadores={pode_definir_operadores} />
      </Deferred>
    </div>
  );
}

PostosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
