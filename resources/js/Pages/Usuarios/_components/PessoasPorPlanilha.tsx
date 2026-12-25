// Incluir ou desligar muitas pessoas por planilha. Primeiro confere (nada grava), depois grava.
// Quem é incluído recebe um link para criar a própria senha; o sistema não manda mensagem.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Stack } from '@/Components/layout';
import { baixarPlanilha } from '@/Lib/planilha';
import { lerPlanilha, textoDoArquivo, type LinhaDePessoa } from './lerPlanilha';
import { pedirJson } from './pedirJson';

interface Resultado { linha: number; quem: string; ok: boolean; msg: string; usuario?: string; link?: string }
interface Resposta { success?: boolean; message?: string; gravou: boolean; feitas: number; linhas: Resultado[] }

const COLUNAS = ['Nome', 'Sobrenome', 'E-mail', 'Usuário', 'Função', 'Ação'];

export default function PessoasPorPlanilha({ onFechar, onGravou }: { onFechar: () => void; onGravou: () => void }) {
  const [linhas, setLinhas] = useState<LinhaDePessoa[]>([]);
  const [r, setR] = useState<Resposta | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const enviar = async (l: LinhaDePessoa[], gravar: boolean) => {
    setOcupado(true);
    setErro(null);
    const { ok, dados } = await pedirJson<Resposta>('/users/planilha', 'POST', { linhas: l, gravar });
    setOcupado(false);
    if (!ok || !dados?.linhas) { setErro(dados?.message ?? 'Não foi possível ler a planilha.'); return; }
    setR(dados);
    if (dados.gravou) onGravou();
  };

  const escolher = async (arquivo?: File) => {
    setR(null);
    if (!arquivo) return;
    const { linhas: l, erro: e } = lerPlanilha(await textoDoArquivo(arquivo));
    setErro(e);
    setLinhas(l);
    if (!e) void enviar(l, false);
  };

  const comLink = r?.linhas.filter((x) => x.link) ?? [];

  return (
    <Sheet open onOpenChange={(o) => !o && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-[760px]" data-contract="pessoas-por-planilha">
        <SheetHeader>
          <SheetTitle>Pessoas por planilha</SheetTitle>
          <SheetDescription>Inclua ou desligue até 100 pessoas por vez. Nada é gravado antes de você conferir.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4">
          <div><Button type="button" size="sm" variant="outline" onClick={() => baixarPlanilha('modelo-pessoas', [{ titulo: 'Pessoas', colunas: COLUNAS, linhas: [['Ana', 'Souza', 'ana@exemplo.com', 'ana.souza', 'Vendedor', 'incluir'], ['', '', 'beto@exemplo.com', '', '', 'desligar']] }])}>Baixar o modelo</Button></div>
          <Stack gap={1}>
            <Label htmlFor="pp-arquivo">Planilha em CSV</Label>
            <Input id="pp-arquivo" type="file" accept=".csv,text/csv" onChange={(e) => void escolher(e.target.files?.[0])} />
          </Stack>
          {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
          {ocupado ? <p role="status" className="text-sm text-muted-foreground">{r ? 'Gravando…' : 'Conferindo…'}</p> : null}
          {r ? (
            <>
              <p role="status" className="text-sm font-medium">{r.gravou ? `${r.feitas} de ${r.linhas.length} gravadas.` : `${r.feitas} de ${r.linhas.length} linhas prontas para gravar.`}</p>
              <table className="w-full text-sm">
                <thead><tr className="border-b text-left text-xs text-muted-foreground"><th scope="col" className="py-2 pr-3 font-medium">Linha</th><th scope="col" className="py-2 pr-3 font-medium">Pessoa</th><th scope="col" className="py-2 font-medium">Resultado</th></tr></thead>
                <tbody>{r.linhas.map((x) => <tr key={x.linha} className="border-b last:border-0"><td className="py-2 pr-3 tabular-nums">{x.linha}</td><td className="py-2 pr-3">{x.quem}</td><td className={x.ok ? 'py-2' : 'py-2 text-destructive'}>{x.msg}</td></tr>)}</tbody>
              </table>
              {comLink.length ? (
                <Stack gap={2}>
                  <p className="text-sm text-muted-foreground">Cada pessoa nova cria a própria senha por um link, que vale 7 dias e uma vez. Baixe agora e envie você mesmo: eles não aparecem de novo aqui.</p>
                  <div><Button type="button" variant="outline" size="sm" onClick={() => baixarPlanilha('links-de-acesso', [{ titulo: 'Links de acesso', colunas: ['Pessoa', 'Usuário', 'Link'], linhas: comLink.map((x) => [x.quem, x.usuario ?? '', x.link ?? '']) }])}>Baixar os links</Button></div>
                </Stack>
              ) : null}
            </>
          ) : null}
        </Stack>
        <SheetFooter className="flex-row justify-end">
          <Button type="button" variant="outline" onClick={onFechar}>{r?.gravou ? 'Fechar' : 'Cancelar'}</Button>
          {r?.gravou ? null : <Button type="button" disabled={ocupado || !r?.feitas} onClick={() => void enviar(linhas, true)}>Gravar as prontas</Button>}
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
