// Passar a empresa para outro dono e levar as funções para outra empresa em arquivo.
import { useState, type ChangeEvent } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { enviar, type Pessoa, type Resposta } from './tipos';

const SITUACAO = {
  nova: (n: number) => `nova, com ${n} permissões`,
  ja_existe: () => 'já existe, fica como está',
  recusada: () => 'não entra, porque a empresa separa essas tarefas',
};
interface Previa { funcoes: { nome: string; situacao: 'nova' | 'ja_existe' | 'recusada'; permissoes: number; fora: number; junta?: string[] }[]; regras: number }

export function DonoEFuncoes({ dono, souDono, pessoas }: { dono: { id: number; nome: string } | null; souDono: boolean; pessoas: Pessoa[] }) {
  const [novo, setNovo] = useState('');
  const [senha, setSenha] = useState('');
  const [arquivo, setArquivo] = useState('');
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [comRegras, setComRegras] = useState(false);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const contar = (r: Resposta) => setAviso(r.msg ? { ok: !!r.success, texto: r.msg } : null);

  const trocar = async () => {
    const quem = pessoas.find((x) => String(x.id) === novo);
    if (!window.confirm(`Passar a empresa para ${quem?.nome ?? 'esta pessoa'}? Só o novo dono consegue desfazer.`)) return;
    const r = await enviar<Resposta>('/seguranca/dono', 'POST', { pessoa: Number(novo), senha });
    contar(r);
    setSenha('');
    if (r.success) router.reload({ only: ['dono', 'sou_dono'] });
  };
  const ler = async (e: ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0];
    if (!f) return;
    const texto = await f.text();
    const r = await enviar<Resposta & { previa?: Previa }>('/seguranca/funcoes', 'POST', { conteudo: texto });
    setArquivo(texto); setPrevia(r.previa ?? null); contar(r);
  };
  const importar = async () => {
    const r = await enviar<Resposta>('/seguranca/funcoes', 'POST', { conteudo: arquivo, confirmar: true, com_regras: comRegras });
    contar(r);
    if (r.success) { setPrevia(null); router.reload({ only: ['funcoes', 'regras'] }); }
  };
  const novas = previa?.funcoes.filter((f) => f.situacao === 'nova').length ?? 0;

  return (
    <Stack gap={5} className="mt-5 border-t border-border pt-5" data-contract="seguranca-dono-e-funcoes">
      {aviso ? <p role="status" className={aviso.ok ? 'text-sm text-muted-foreground' : 'text-sm text-destructive'}>{aviso.texto}</p> : null}
      <section className="space-y-3">
        <div><h2 className="text-sm font-semibold text-foreground">Dono da conta</h2>
          <p className="text-xs text-muted-foreground">{dono ? `Hoje é ${dono.nome}. ` : ''}{souDono ? 'O novo dono precisa ser administrador ativo, sem data para sair.' : 'Só o dono passa a empresa para outra pessoa.'}</p></div>
        {souDono ? (
          <Inline wrap align="end" gap={3}>
            <div className="space-y-1"><Label htmlFor="dono-novo">Novo dono</Label>
              <Select value={novo} onValueChange={setNovo}><SelectTrigger id="dono-novo" className="w-56"><SelectValue placeholder="Escolha a pessoa" /></SelectTrigger>
                <SelectContent>{pessoas.filter((x) => x.ativo && x.id !== dono?.id).map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome || x.usuario}</SelectItem>)}</SelectContent></Select></div>
            <div className="space-y-1"><Label htmlFor="dono-senha">Sua senha</Label><Input id="dono-senha" type="password" autoComplete="current-password" className="w-48" value={senha} onChange={(e) => setSenha(e.target.value)} /></div>
            <Button variant="outline" disabled={!novo || !senha} onClick={() => void trocar()}>Passar a empresa</Button>
          </Inline>
        ) : null}
      </section>

      <section className="space-y-3 border-t border-border pt-5">
        <div><h2 className="text-sm font-semibold text-foreground">Levar as funções para outra empresa</h2>
          <p className="text-xs text-muted-foreground">Baixe aqui e envie na outra empresa. Loja e tabela de preço não vão. Função que já existe lá com o mesmo nome fica como está.</p></div>
        <Inline wrap align="end" gap={3}>
          <Button asChild variant="outline"><a href="/seguranca/funcoes.json">Baixar funções</a></Button>
          <div className="space-y-1"><Label htmlFor="funcoes-arquivo">Receber de outra empresa</Label><Input id="funcoes-arquivo" type="file" accept="application/json,.json" className="w-72" onChange={(e) => void ler(e)} /></div>
        </Inline>
        {previa ? (
          <Stack gap={3} className="rounded-md bg-muted/50 p-3 text-sm">
            <ul className="space-y-1">{previa.funcoes.map((f) => <li key={f.nome}><b>{f.nome}</b>: {SITUACAO[f.situacao](f.permissoes)}{f.situacao === 'nova' && f.fora ? ` (${f.fora} não existem aqui)` : ''}{f.situacao !== 'ja_existe' && f.junta?.length ? `. Junta tarefas que convém separar: ${f.junta.join('; ').toLowerCase()}` : ''}</li>)}</ul>
            {previa.regras ? <Inline gap={2}><Checkbox id="com-regras" checked={comRegras} onCheckedChange={(v) => setComRegras(v === true)} /><Label htmlFor="com-regras" className="font-normal">Trazer também as regras de senha e de conferência</Label></Inline> : null}
            <div><Button size="sm" disabled={novas === 0 && !comRegras} onClick={() => void importar()}>{novas === 1 ? 'Criar 1 função' : `Criar ${novas} funções`}</Button></div>
          </Stack>
        ) : null}
      </section>
    </Stack>
  );
}
