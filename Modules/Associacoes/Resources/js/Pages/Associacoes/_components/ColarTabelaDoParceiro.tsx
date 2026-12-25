// Tabela de preços do parceiro colada de uma vez (US-ASSOC-050). A leitura do preço é do servidor
// (TabelaDoParceiro::ler); aqui só mostra a prévia que ele devolve — o que cria, o que atualiza com o
// preço de antes e o de depois, e os erros. Com erro, não deixa gravar.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { primeiroErro } from './ConfirmarAcao';
import { ErroDaAcao } from './ErroDaAcao';

interface LinhaPrevia {
  linha: number; exame: string; preco_desconto: number; preco_particular: number | null;
  acao: 'criar' | 'atualizar'; antes_desconto: number | null; antes_particular: number | null;
}
interface Previa { linhas: LinhaPrevia[]; erros: string[]; criar: number; atualizar: number }

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const brl = (v: number | null) => (v === null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));

export function ColarTabelaDoParceiro({ associacoes, parceiros, onFim }: { associacoes: { id: number; nome: string }[]; parceiros: string[]; onFim: () => void }) {
  const [dados, setDados] = useState({ associacao_id: associacoes[0]?.id ?? 0, parceiro: '', tipo: 'consulta', exige_aprovacao: false, tabela: '' });
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const mudar = (campo: keyof typeof dados, valor: string | number | boolean) => { setDados((d) => ({ ...d, [campo]: valor })); setPrevia(null); };

  const verPrevia = async () => {
    setErro(null);
    setOcupado(true);
    // Sem rede o fetch rejeita: sem isto o botão ficava travado e sem explicação.
    const res = await fetch('/associacoes/para-o-associado/parceiros/tabela/previa', {
      method: 'POST', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(dados),
    }).catch(() => null);
    const json = res ? await res.json().catch(() => ({})) : {};
    setOcupado(false);
    if (res?.ok) setPrevia(json as Previa);
    else setErro((json as { message?: string }).message ?? 'Não deu para ler a tabela agora.');
  };
  const gravar = () => {
    setErro(null);
    router.post('/associacoes/para-o-associado/parceiros/tabela', dados, {
      preserveScroll: true,
      onSuccess: onFim,
      onError: (er) => setErro(primeiroErro(er)),
    });
  };

  return (
    <Stack gap={3} data-contract="colar-tabela">
      <Text size="sm" tone="muted">Cole da planilha, uma linha por procedimento: procedimento, preço da associação e, se quiser, preço particular. Separe por tab, ponto e vírgula ou barra. Procedimento que já existe neste parceiro tem o preço atualizado.</Text>
      <Inline gap={3} wrap align="end">
        {associacoes.length > 1 && (
          <Stack gap={1}>
            <Label htmlFor="ct-assoc">Associação</Label>
            <Select value={String(dados.associacao_id)} onValueChange={(v) => mudar('associacao_id', Number(v))}>
              <SelectTrigger id="ct-assoc" className="min-h-11 w-56"><SelectValue /></SelectTrigger>
              <SelectContent>{associacoes.map((a) => <SafeSelectItem key={a.id} value={String(a.id)}>{a.nome}</SafeSelectItem>)}</SelectContent>
            </Select>
          </Stack>
        )}
        <Stack gap={1}>
          <Label htmlFor="ct-parceiro">Parceiro</Label>
          <Input id="ct-parceiro" list="ct-parceiros" className="w-64" value={dados.parceiro} onChange={(e) => mudar('parceiro', e.target.value)} placeholder="Laboratório, clínica" />
          <datalist id="ct-parceiros">{parceiros.map((p) => <option key={p} value={p} />)}</datalist>
        </Stack>
        <Stack gap={1}>
          <Label htmlFor="ct-tipo">Tipo</Label>
          <Select value={dados.tipo} onValueChange={(v) => mudar('tipo', v)}>
            <SelectTrigger id="ct-tipo" className="min-h-11 w-40"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SafeSelectItem value="consulta">Consulta</SafeSelectItem>
              <SafeSelectItem value="exame">Exame</SafeSelectItem>
            </SelectContent>
          </Select>
        </Stack>
      </Inline>
      <Inline gap={2}>
        <Checkbox id="ct-aprova" checked={dados.exige_aprovacao} onCheckedChange={(v) => mudar('exige_aprovacao', v === true)} />
        <Label htmlFor="ct-aprova">A associação aprova cada voucher antes (gratuidade ou vagas limitadas)</Label>
      </Inline>
      <Stack gap={1}>
        <Label htmlFor="ct-tabela">Tabela</Label>
        <Textarea id="ct-tabela" rows={8} className="font-mono text-sm" value={dados.tabela} onChange={(e) => mudar('tabela', e.target.value)} placeholder={'Reumatologia\t400,00\t550,00\nClínica médica\t120,00\t150,00'} />
      </Stack>
      <ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} />
      {previa && (
        <Stack gap={2} data-contract="previa-tabela">
          {previa.erros.map((e) => <Text key={e} size="sm" tone="destructive" role="alert">{e}</Text>)}
          <Text size="sm" weight="medium">{previa.criar} novos · {previa.atualizar} com preço atualizado</Text>
          <div className="overflow-x-auto"><table className="w-full text-sm">
            <caption className="sr-only">Prévia da tabela do parceiro</caption>
            <thead><tr className="text-left text-muted-foreground"><th scope="col" className="py-1">Linha</th><th scope="col">Procedimento</th><th scope="col">Preço da associação</th><th scope="col">Preço particular</th><th scope="col">O que muda</th></tr></thead>
            <tbody>
              {previa.linhas.map((l) => (
                <tr key={l.linha} className="border-t border-border">
                  <td className="py-1">{l.linha}</td>
                  <td>{l.exame}</td>
                  <td>{l.acao === 'atualizar' && l.antes_desconto !== l.preco_desconto ? `${brl(l.antes_desconto)} → ` : ''}{brl(l.preco_desconto)}</td>
                  <td>{l.acao === 'atualizar' && l.antes_particular !== l.preco_particular ? `${brl(l.antes_particular)} → ` : ''}{brl(l.preco_particular)}</td>
                  <td>{l.acao === 'criar' ? 'Novo' : 'Atualiza'}</td>
                </tr>
              ))}
            </tbody>
          </table></div>
        </Stack>
      )}
      <Inline gap={2}>
        <Button type="button" variant="outline" disabled={ocupado || dados.tabela.trim() === '' || dados.parceiro.trim() === ''} onClick={verPrevia}>Ver o que muda</Button>
        <Button type="button" disabled={!previa || previa.erros.length > 0 || previa.linhas.length === 0} onClick={gravar}>
          {previa ? `Gravar ${previa.linhas.length} ${previa.linhas.length === 1 ? 'linha' : 'linhas'}` : 'Gravar'}
        </Button>
        <Button type="button" variant="ghost" onClick={onFim}>Cancelar</Button>
      </Inline>
    </Stack>
  );
}
