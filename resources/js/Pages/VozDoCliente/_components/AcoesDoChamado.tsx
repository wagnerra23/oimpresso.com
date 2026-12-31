// O que se faz com o chamado aberto: aceitar, perguntar, concluir com resposta, juntar o repetido, reabrir
// ([W] 2026-12-22, ADR 0507). Quem decide o que cada situação aceita é o servidor (TriarChamado); aqui só
// se mostra o botão que cabe.

import { useEffect, useState, type FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { modulosDoMenu, temEquipe } from '@/Lib/abas-chamados';
import { falar } from '@/Lib/chamados';
import { tituloSugerido, type Chamado } from './chamado';

/** O que ajuda a decidir o chamado, quando o dono liga (US-FORJA-030). */
export interface Ajuda { parecidas: boolean; ia: boolean; esquecer: boolean; equipe?: Array<{ login: string; nome: string }> }
interface Parecida { id: string; titulo: string; situacao?: string }

type Acao = 'aceitar' | 'perguntar' | 'fechar';

/** Espelha TriarChamado::MOTIVOS. `respondido` é só do elogio e não aparece como escolha. */
const MOTIVOS = [
  { id: 'resolvido', label: 'Resolvido' },
  { id: 'duvida', label: 'Era uma dúvida' },
  { id: 'duplicado', label: 'Duplicado' },
  { id: 'nao_vamos_fazer', label: 'Não vamos fazer' },
];
const QUEM = [
  { id: 'equipe', label: 'Vai direto para a equipe' },
  { id: 'claude', label: 'O Claude tenta primeiro' },
];

const SEM_CONEXAO = 'Não foi possível salvar. O que você escreveu continua aqui.';

/** `shell` traz o número ao lado do item no menu. Sem `flash`: o aviso daqui já traz o Desfazer. */
const RECARREGA = ['sinais', 'abertos', 'contagem', 'mais_antigo', 'shell', 'errors'];

function Escolhas({ nome, valor, mudar, opcoes }: { nome: string; valor: string; mudar: (v: string) => void; opcoes: typeof MOTIVOS }) {
  return (
    <RadioGroup value={valor} onValueChange={mudar} aria-label={nome}>
      {opcoes.map((o) => (
        <Inline key={o.id} gap={2} align="center">
          <RadioGroupItem id={`escolha-${o.id}`} value={o.id} />
          <Label htmlFor={`escolha-${o.id}`}>{o.label}</Label>
        </Inline>
      ))}
    </RadioGroup>
  );
}

function Janela({ c, acao, decideDireto, abertos, ajuda, fechar, desfazer }: {
  ajuda?: Ajuda;
  c: Chamado; acao: Acao; decideDireto: boolean; abertos: Array<{ id: number; texto: string }>; fechar: () => void; desfazer: () => void;
}) {
  const elogio = c.tipo === 'elogio';
  const modulos = [...new Set([...modulosDoMenu(usePage().props), ...(c.modulo ? [c.modulo] : [])])].sort((a, b) => a.localeCompare(b, 'pt-BR'));
  const [titulo, setTitulo] = useState(tituloSugerido(c));
  const [quem, setQuem] = useState('claude');
  const [pessoa, setPessoa] = useState('');
  const equipe = ajuda?.equipe ?? [];
  const [modulo, setModulo] = useState(c.modulo ?? '');
  const [motivo, setMotivo] = useState(elogio ? 'respondido' : c.status === 'pending' ? 'nao_vamos_fazer' : 'resolvido');
  const [texto, setTexto] = useState(elogio && acao === 'fechar' ? 'Obrigado! A equipe toda leu.' : '');
  const [igual, setIgual] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [falhou, setFalhou] = useState(false);
  const [indo, setIndo] = useState(false);
  const [parecidas, setParecidas] = useState<Parecida[]>([]);
  const [pensando, setPensando] = useState(false);
  const [procurou, setProcurou] = useState(false);
  const repetido = acao === 'fechar' && motivo === 'duplicado';
  const nome = c.autor ?? 'Quem relatou';

  // Antes de aceitar: a mesma coisa pode já estar na fila da equipe.
  const procura = acao === 'aceitar' && !!ajuda?.parecidas;
  useEffect(() => {
    if (!procura) return;
    let vale = true;
    void falar<{ parecidos: Parecida[] }>('/forja/tarefas/parecidos', { texto: c.texto.slice(0, 2000), chamado: c.id }).then((r) => { if (vale) setParecidas(r.dados?.parecidos ?? []); });
    return () => { vale = false; };
  }, [procura, c.texto, c.id]);

  /** O mesmo pedido escrito com outras palavras: aí só a IA acha. */
  const procurarComIa = async () => {
    setPensando(true);
    setErro(null);
    const r = await falar<{ parecidos: Parecida[] }>('/forja/tarefas/parecidos-ia', { texto: c.texto.slice(0, 2000), chamado: c.id });
    if (r.dados) { setParecidas(r.dados.parecidos); setProcurou(true); } else setErro(r.msg);
    setPensando(false);
  };

  /** A IA escreve; a pessoa lê, muda e é quem manda. */
  const pedirIa = async () => {
    setPensando(true);
    setErro(null);
    const relato = c.texto.slice(0, 4000);
    if (acao === 'aceitar') {
      const r = await falar<{ sugestao: { titulo: string; modulo: string | null } }>('/forja/tarefas/sugerir', { relato: relato.padEnd(10), modulos });
      if (r.dados) { setTitulo(r.dados.sugestao.titulo); if (r.dados.sugestao.modulo) setModulo(r.dados.sugestao.modulo); } else setErro(r.msg);
    } else {
      const r = await falar<{ texto: string }>('/forja/tarefas/rascunho', { texto: `PEDIDO: ${relato}\nCOMO TERMINOU: ${MOTIVOS.find((m) => m.id === motivo)?.label ?? ''}. ${texto}` });
      if (r.dados) setTexto(r.dados.texto.slice(0, 500)); else setErro(r.msg);
    }
    setPensando(false);
  };

  const confirmar = (e: FormEvent) => {
    e.preventDefault();
    const falta = acao === 'aceitar' ? (titulo.trim().length < 5 && 'Escreva o que precisa ser feito.') || (quem === 'equipe' && equipe.length > 0 && !pessoa && 'Escolha quem da equipe vai fazer.')
      : acao === 'perguntar' ? !texto.trim() && 'Escreva a pergunta.'
      : repetido ? !igual && 'Escolha o chamado que já existe.'
      : !texto.trim() && 'Escreva a resposta.';
    if (falta) { setErro(falta); return; }

    const dados: Record<string, string> = acao === 'aceitar' ? { titulo: titulo.trim(), modulo, quem: quem === 'equipe' && pessoa ? pessoa : quem }
      : acao === 'perguntar' ? { pergunta: texto.trim() }
      : repetido ? { motivo, igual_a: igual } : { motivo, resposta: texto.trim() };
    let respondeu = false;
    router.post(`/voz-do-cliente/${c.id}/${acao}`, dados, {
      only: RECARREGA,
      preserveScroll: true,
      preserveState: true,
      onStart: () => { setIndo(true); setErro(null); },
      onSuccess: () => {
        respondeu = true;
        fechar();
        const id = `chamado-${c.id}`;
        // A pergunta já foi lida por alguém: não se desfaz.
        if (acao === 'perguntar') toast.success('Pergunta enviada.', { id });
        else {
          toast.success(acao === 'aceitar' ? `Chamado ${c.id} aceito.` : repetido ? `Chamado ${c.id} junto com o ${igual}.` : `Chamado ${c.id} concluído.`, {
            id, duration: 8000, action: { label: c.status === 'pending' ? 'Desfazer' : 'Reabrir', onClick: desfazer },
          });
        }
      },
      onError: (erros) => { respondeu = true; setErro(Object.values(erros)[0] ?? SEM_CONEXAO); },
      // Rede ou servidor fora: nem sucesso nem erro de campo. A janela fica com o que foi escrito.
      onFinish: () => { setIndo(false); setFalhou(!respondeu); if (!respondeu) setErro(SEM_CONEXAO); },
    });
  };

  const [cabeca, botao] = acao === 'aceitar' ? [`Aceitar o chamado ${c.id}`, 'Aceitar chamado']
    : acao === 'perguntar' ? [`Perguntar sobre o chamado ${c.id}`, 'Enviar pergunta']
    : elogio ? [`Responder o chamado ${c.id}`, 'Enviar resposta'] : [`Concluir o chamado ${c.id}`, 'Concluir chamado'];
  const explica = acao === 'aceitar'
    ? decideDireto ? 'Vai para Em andamento e aparece na Equipe com o mesmo número.' : 'Vai para Em andamento e espera a aprovação na Jana antes de começar.'
    : acao === 'perguntar' ? c.pelo_whatsapp ? `${nome} recebe a pergunta no WhatsApp, e a resposta aparece aqui. O chamado continua onde está.` : `${nome} responde aqui no sistema, em “Meus chamados”. O chamado continua onde está.`
    : repetido ? 'Quando o outro terminar, quem relatou este recebe a mesma resposta.'
    : c.pelo_whatsapp ? `${nome} recebe esta resposta no WhatsApp. Dá para reabrir depois.`
    : c.tem_quem_ouca ? `${nome} recebe esta resposta aqui no sistema. Dá para reabrir depois.` : 'O relato veio sem usuário: a resposta fica só no chamado.';

  return (
    <Dialog open onOpenChange={(v) => !v && !indo && fechar()}>
      <DialogContent>
        <form onSubmit={confirmar} className="space-y-4" noValidate>
          <DialogHeader>
            <DialogTitle>{cabeca}</DialogTitle>
            <DialogDescription>{explica}</DialogDescription>
          </DialogHeader>

          {acao === 'aceitar' && (
            <>
              <div className="space-y-2">
                <Label htmlFor="chamado-titulo">O que precisa ser feito</Label>
                <Input id="chamado-titulo" value={titulo} maxLength={200} aria-invalid={erro ? true : undefined} aria-describedby="chamado-titulo-ajuda" onChange={(e) => setTitulo(e.target.value)} />
                <p id="chamado-titulo-ajuda" className="text-xs text-muted-foreground">
                  {tituloSugerido(c) && 'Título sugerido: confira e mude se precisar. '}Toda a equipe vê, então não escreva nome nem dado do cliente.
                </p>
              </div>
              {parecidas.length > 0 && (
                <div className="space-y-1 rounded-md bg-muted p-3 text-sm" role="status">
                  <p className="font-medium">Já existe algo parecido?</p>
                  {parecidas.map((p) => p.situacao === 'entrada' ? <p key={p.id}>Na Entrada, {p.id}: {p.titulo}</p> : <p key={p.id}><a className="text-primary hover:underline" href={`/forja/trabalho?tarefa=${encodeURIComponent(p.id)}`} target="_blank" rel="noreferrer">{p.titulo}</a></p>)}
                </div>
              )}
              {procurou && parecidas.length === 0 && <p className="text-sm text-muted-foreground" role="status">A IA não achou pedido igual a este.</p>}
              <Escolhas nome="Quem começa" valor={quem} mudar={setQuem} opcoes={QUEM} />
              {quem === 'equipe' && equipe.length > 0 && (
                <div className="space-y-2">
                  <Label htmlFor="chamado-pessoa">Quem da equipe</Label>
                  <Select value={pessoa} onValueChange={(v) => { setPessoa(v); setErro(null); }}>
                    <SelectTrigger id="chamado-pessoa" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>{equipe.map((p) => <SelectItem key={p.login} value={p.login}>{p.nome}</SelectItem>)}</SelectContent>
                  </Select>
                </div>
              )}
              {modulos.length > 0 && (
                <div className="space-y-2">
                  <Label htmlFor="chamado-modulo">Módulo</Label>
                  <Select value={modulo} onValueChange={setModulo}>
                    <SelectTrigger id="chamado-modulo" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>{modulos.map((m) => <SelectItem key={m} value={m}>{m}</SelectItem>)}</SelectContent>
                  </Select>
                </div>
              )}
            </>
          )}

          {acao === 'fechar' && !elogio && <Escolhas nome="Como terminou" valor={motivo} mudar={(v) => { setMotivo(v); setErro(null); }} opcoes={MOTIVOS} />}

          {repetido && (
            <div className="space-y-2">
              <Label htmlFor="chamado-igual">É igual a qual chamado?</Label>
              <Select value={igual} onValueChange={setIgual}>
                <SelectTrigger id="chamado-igual" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>
                  {abertos.filter((x) => x.id !== c.id).map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.id} · {x.texto}</SelectItem>)}
                </SelectContent>
              </Select>
            </div>
          )}

          {acao !== 'aceitar' && !repetido && (
            <div className="space-y-2">
              <Label htmlFor="chamado-texto">{acao === 'perguntar' ? 'Pergunta' : 'Resposta'}</Label>
              <Textarea id="chamado-texto" rows={3} maxLength={500} value={texto} aria-invalid={erro ? true : undefined} aria-describedby="chamado-texto-ajuda" onChange={(e) => setTexto(e.target.value)} />
              <p id="chamado-texto-ajuda" className="text-xs text-muted-foreground">
                {acao === 'perguntar' ? 'Uma pergunta por vez ajuda a pessoa a responder.' : 'Diga em uma frase como terminou.'}
              </p>
            </div>
          )}

          {ajuda?.ia && !elogio && (acao === 'aceitar' || (acao === 'fechar' && !repetido)) && (
            <Inline gap={2} wrap>
              {acao === 'aceitar' && !procurou && <Button type="button" size="sm" variant="outline" disabled={pensando || indo} onClick={() => void procurarComIa()}>Procurar igual com a IA</Button>}
              <Button type="button" size="sm" variant="outline" disabled={pensando || indo} onClick={() => void pedirIa()}>{pensando ? 'Pensando…' : acao === 'aceitar' ? 'Sugerir com a IA' : 'Escrever com a IA'}</Button>
            </Inline>
          )}

          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}

          <DialogFooter>
            <Button type="button" variant="outline" disabled={indo} onClick={fechar}>Cancelar</Button>
            <Button type="submit" disabled={indo}>{falhou ? 'Tentar de novo' : botao}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

export default function AcoesDoChamado({ c, decideDireto, abertos, ajuda }: {
  c: Chamado;
  ajuda?: Ajuda;
  /** Superadmin: começa direto; o dos outros espera a decisão na Jana. */
  decideDireto: boolean;
  abertos: Array<{ id: number; texto: string }>;
}) {
  const veEquipe = temEquipe(usePage().props);
  const [acao, setAcao] = useState<Acao | null>(null);
  const [indo, setIndo] = useState(false);
  const { pedir, dialogo } = useConfirmarAcao();
  const elogio = c.tipo === 'elogio';
  const aberto = c.status !== 'closed';

  const reabrir = () => {
    let respondeu = false;
    router.post(`/voz-do-cliente/${c.id}/reabrir`, {}, {
      only: RECARREGA,
      preserveScroll: true,
      preserveState: true,
      onStart: () => setIndo(true),
      onSuccess: () => { respondeu = true; toast.success(`Chamado ${c.id} voltou para a Entrada.`, { id: `chamado-${c.id}` }); },
      onError: (erros) => { respondeu = true; toast.error(Object.values(erros)[0] ?? 'Nada mudou.', { id: `chamado-${c.id}` }); },
      onFinish: () => {
        setIndo(false);
        if (!respondeu) toast.error('Não foi possível salvar. Nada mudou.', { id: `chamado-${c.id}`, action: { label: 'Tentar de novo', onClick: reabrir } });
      },
    });
  };

  // Pedido pela LGPD (UC-DEV-120).
  const esquecer = () => router.post(`/voz-do-cliente/${c.id}/esquecer`, {}, {
    only: RECARREGA, preserveScroll: true, preserveState: true,
    onStart: () => setIndo(true),
    onSuccess: () => { toast.success(`O chamado ${c.id} não diz mais de quem é. O histórico protegido da tarefa guarda o registro antigo, sem acesso pelas telas.`); },
    onError: (erros) => { toast.error(Object.values(erros)[0] ?? 'Nada mudou.'); },
    onFinish: () => setIndo(false),
  });

  return (
    <div data-contract="triagem">
      <Inline gap={2} wrap>
        {c.status === 'pending' && (elogio
          ? <Button size="sm" onClick={() => setAcao('fechar')}>Responder</Button>
          : <Button size="sm" onClick={() => setAcao('aceitar')}>Aceitar</Button>)}
        {c.espera_decisao && decideDireto && <Button asChild size="sm"><Link href="/ia/unica?canal=chamados">Decidir na Jana</Link></Button>}
        {c.status === 'triaged' && c.us && veEquipe && (
          <Button asChild size="sm" variant="outline"><Link href={`/forja/trabalho?q=${encodeURIComponent(c.us)}`}>Ver na Equipe</Link></Button>
        )}
        {aberto && !elogio && !c.espera_decisao && c.vez !== 'pessoa' && (c.tem_quem_ouca || c.pelo_whatsapp) && (
          <Button size="sm" variant="outline" onClick={() => setAcao('perguntar')}>Perguntar</Button>
        )}
        {c.status === 'triaged' && !c.espera_decisao && <Button size="sm" variant="outline" onClick={() => setAcao('fechar')}>Concluir</Button>}
        {c.status === 'pending' && !elogio && <Button size="sm" variant="outline" onClick={() => setAcao('fechar')}>Fechar sem fazer</Button>}
        {!aberto && <Button size="sm" variant="outline" disabled={indo} onClick={reabrir}>Reabrir</Button>}
        {!aberto && ajuda?.esquecer && c.autor && <Button size="sm" variant="ghost" disabled={indo} onClick={() => pedir({
          titulo: 'Apagar os dados de quem relatou?', descricao: 'Somem o nome, o telefone, o e-mail e o documento, também do texto e da tarefa. O relato fica. O histórico protegido da tarefa guarda o registro antigo, sem acesso pelas telas. Ao responder à pessoa, não diga que tudo foi apagado. Não tem volta.', rotuloConfirmar: 'Apagar dados', perigo: true, onConfirmar: esquecer,
        })}>Apagar dados de quem relatou</Button>}
      </Inline>
      {dialogo}
      {acao && <Janela c={c} acao={acao} decideDireto={decideDireto} abertos={abertos} ajuda={ajuda} fechar={() => setAcao(null)} desfazer={reabrir} />}
    </div>
  );
}
