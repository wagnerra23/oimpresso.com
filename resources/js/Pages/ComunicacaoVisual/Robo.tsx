/**
 * Pages/ComunicacaoVisual/Robo — o assistente virtual que responde o cliente no WhatsApp (US-COMVIS-080).
 *
 * @see Robo.charter.md · Robo.casos.md · Modules/ComunicacaoVisual/Http/Controllers/RoboController.php
 */
import { useState, type ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Bot } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { Recusa } from './_components/campo';
import { API, chamar, ddmm, hora, useAcao } from './_lib/campo';

interface Opcao { id: number; nome: string }
export interface Resposta { texto: string; desfecho: 'conversa' | 'preco' | 'andamento' | 'pessoa' | 'parar'; motivo: string | null }
interface Fala { de: 'cliente' | 'robo'; texto: string; desfecho?: Resposta['desfecho'] }
export interface PropsRobo {
  ligadoNoSistema: boolean; canais: Opcao[]; materiais: Opcao[]; ajuste: { canais: number[]; materiais: number[] }; apresentacao: string;
  ultimas: { quando: string; contato: string; desfecho: Resposta['desfecho']; motivo: string | null; conversa_id: number }[];
}

const DESFECHO: Record<Resposta['desfecho'], string> = { conversa: 'Conversando', preco: 'Passou o preço', andamento: 'Disse o andamento', pessoa: 'Chamou uma pessoa', parar: 'Parou a pedido' };
const MOTIVO: Record<string, string> = {
  pediu: 'o cliente pediu', desconto: 'desconto ou pagamento', reclamacao: 'reclamação', nao_sei: 'não sabia responder', arquivo: 'mandou arquivo', limite_do_dia: 'muitas respostas no dia', limite_de_ia: 'limite de IA', erro: 'falha na leitura', nao_saiu: 'a resposta não saiu',
  pede_mais: 'instalação, arte ou estrutura', fora_da_tabela: 'fora da tabela', sem_tabela: 'sem material liberado', sem_preco: 'sem preço', telefone_sem_cadastro: 'telefone sem cadastro', telefone_repetido: 'telefone em dois cadastros',
  sem_pedido: 'sem pedido aberto', pedido_pede_atencao: 'pedido parado ou atrasado', falta_material: 'faltou o material', falta_medida: 'faltou a medida', pediu_para_parar: 'o cliente pediu',
};

export default function Robo({ ligadoNoSistema, canais, materiais, ajuste, apresentacao, ultimas }: PropsRobo) {
  return (
    <>
      <Head title="Comunicação Visual: assistente virtual" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Bot className="h-5 w-5 text-primary" aria-hidden="true" />} title="Assistente virtual" subtitle="Responde o cliente no WhatsApp com preço de tabela e andamento, e chama uma pessoa no resto." below={<ModuleTabs modulo="Comunicação Visual" active="robo" />} />
      </div>
      <Stack gap={4} className="p-6">
        {!ligadoNoSistema && <p role="status" className="rounded-md border border-border bg-muted px-4 py-3 text-sm">O assistente ainda não fala com clientes: falta ligar no servidor. Você já pode ajustar e testar aqui.</p>}
        <Grid cols={1} gap={4} className="items-start lg:grid-cols-2">
          <Ajuste canais={canais} materiais={materiais} ajuste={ajuste} />
          <Teste apresentacao={apresentacao} />
        </Grid>
        <Ultimas ultimas={ultimas} />
      </Stack>
    </>
  );
}

function Escolhas({ titulo, vazio, opcoes, marcados, onMudar }: { titulo: string; vazio: string; opcoes: Opcao[]; marcados: number[]; onMudar: (ids: number[]) => void }) {
  const chave = titulo.replace(/\W+/g, '-').toLowerCase();
  return (
    <fieldset>
      <legend className="mb-2 text-sm font-medium">{titulo}</legend>
      {opcoes.length === 0 ? <p className="text-sm text-muted-foreground">{vazio}</p> : (
        <Stack gap={2} className="max-h-64 overflow-y-auto">
          {opcoes.map((o) => (
            <Inline key={o.id} gap={2}>
              <Checkbox id={`${chave}-${o.id}`} checked={marcados.includes(o.id)} onCheckedChange={(v) => onMudar(v === true ? [...marcados, o.id] : marcados.filter((x) => x !== o.id))} />
              <Label htmlFor={`${chave}-${o.id}`} className="font-normal">{o.nome}</Label>
            </Inline>
          ))}
        </Stack>
      )}
    </fieldset>
  );
}

export function Ajuste({ canais, materiais, ajuste }: Pick<PropsRobo, 'canais' | 'materiais' | 'ajuste'>) {
  const { ocupado, erro, agir } = useAcao(['ajuste']);
  const [c, setC] = useState(ajuste.canais);
  const [m, setM] = useState(ajuste.materiais);
  const igual = [...c].sort().join() === [...ajuste.canais].sort().join() && [...m].sort().join() === [...ajuste.materiais].sort().join();
  return (
    <Card data-contract="ajuste">
      <CardHeader><CardTitle>Onde e do que ele fala</CardTitle></CardHeader>
      <CardContent><Stack gap={4}>
        <Escolhas titulo="Canais em que responde" vazio="Nenhum WhatsApp conectado nesta empresa." opcoes={canais} marcados={c} onMudar={setC} />
        <Escolhas titulo="Materiais com preço liberado" vazio="Nenhum material com preço de venda. Cadastre em Materiais." opcoes={materiais} marcados={m} onMudar={setM} />
        <p className="text-sm text-muted-foreground">Desconto, instalação, arte, reclamação e pedido atrasado sempre vão para uma pessoa.</p>
        <Recusa erro={erro} />
        <div><Button type="button" size="sm" disabled={ocupado || igual} onClick={() => void agir(() => chamar('PUT', `${API}/robo`, { canais: c, materiais: m }))}>Salvar</Button></div>
      </Stack></CardContent>
    </Card>
  );
}

export function Teste({ apresentacao }: { apresentacao: string }) {
  const { parada } = useLimiteDaIa();
  const [falas, setFalas] = useState<Fala[]>([]);
  const [texto, setTexto] = useState('');
  const [telefone, setTelefone] = useState('');
  const [lendo, setLendo] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const acabou = ['pessoa', 'parar'].includes(falas.at(-1)?.desfecho ?? '');

  async function mandar() {
    const conversa: Fala[] = [...falas, { de: 'cliente', texto: texto.trim() }];
    setFalas(conversa); setTexto(''); setLendo(true); setErro(null);
    try {
      const r = await chamar<Resposta & Record<string, unknown>>('POST', `${API}/robo/testar`, { telefone: telefone || null, conversa: conversa.slice(-20).map(({ de, texto: t }) => ({ de, texto: t.slice(0, 1000) })) });
      setFalas([...conversa, { de: 'robo', texto: conversa.length === 1 ? `${apresentacao}\n\n${r.texto}` : r.texto, desfecho: r.desfecho }]);
    } catch (e) { setErro((e as Error).message); setFalas(falas); setTexto(conversa.at(-1)!.texto); } finally { setLendo(false); }
  }

  return (
    <Card data-contract="teste">
      <CardHeader><CardTitle>Testar a conversa</CardTitle></CardHeader>
      <CardContent><Stack gap={3}>
        <p className="text-sm text-muted-foreground">Escreva como se fosse o cliente. Nada é enviado. Cada resposta usa o limite de IA do mês.</p>
        <Stack gap={1}><Label htmlFor="robo-telefone">Telefone do cliente, para testar o andamento</Label><Input id="robo-telefone" inputMode="tel" maxLength={30} className="max-w-56!" value={telefone} onChange={(e) => setTelefone(e.target.value)} /></Stack>
        <Stack gap={2} role="log" aria-label="Conversa de teste" className="min-h-40 rounded-md bg-muted p-3">
          {falas.length === 0 && <p className="text-sm text-muted-foreground">Ex.: quanto fica uma lona de 3 por 1?</p>}
          {falas.map((f, i) => (
            <div key={i} className={f.de === 'cliente' ? 'ml-auto max-w-[85%] rounded-lg bg-primary px-3 py-2 text-sm text-primary-foreground' : 'mr-auto max-w-[85%] rounded-lg border border-border bg-card px-3 py-2 text-sm'}>
              <p className="whitespace-pre-wrap">{f.texto}</p>
              {f.desfecho && f.desfecho !== 'conversa' && <Badge variant="outline" className="mt-2">{DESFECHO[f.desfecho]}</Badge>}
            </div>
          ))}
          {lendo && <p className="text-sm text-muted-foreground">Lendo…</p>}
        </Stack>
        <Recusa erro={erro} />
        {acabou ? <div><Button type="button" size="sm" variant="outline" onClick={() => setFalas([])}>Começar outra conversa</Button></div> : (
          <form onSubmit={(e) => { e.preventDefault(); void mandar(); }}>
            <Inline gap={2}><Input aria-label="Mensagem do cliente" maxLength={1000} className="flex-1 w-auto!" value={texto} onChange={(e) => setTexto(e.target.value)} /><Button type="submit" size="sm" disabled={lendo || parada || texto.trim() === ''}>Mandar</Button></Inline>
          </form>
        )}
        {parada && <p className="text-sm text-muted-foreground">Sem IA disponível neste mês.</p>}
      </Stack></CardContent>
    </Card>
  );
}

export function Ultimas({ ultimas }: Pick<PropsRobo, 'ultimas'>) {
  return (
    <Card data-contract="ultimas">
      <CardHeader><CardTitle>Últimas respostas</CardTitle></CardHeader>
      <CardContent>
        {ultimas.length === 0 ? <p className="text-sm text-muted-foreground">Ele ainda não respondeu ninguém.</p> : (
          <ul className="divide-y divide-border text-sm">
            {ultimas.map((u, i) => (
              <li key={i} className="py-2"><Inline wrap gap={2}>
                <span className="tabular-nums text-muted-foreground">{ddmm(u.quando)} {hora(u.quando)}</span><span>{u.contato}</span>
                <Badge variant={u.desfecho === 'pessoa' ? 'warning' : 'neutral'}>{DESFECHO[u.desfecho]}</Badge>
                {u.motivo && MOTIVO[u.motivo] && <span className="text-muted-foreground">{MOTIVO[u.motivo]}</span>}
              </Inline></li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

Robo.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Assistente virtual' }]}>{page}</AppShellV2>
);
