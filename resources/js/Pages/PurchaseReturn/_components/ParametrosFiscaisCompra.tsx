// PurchaseReturn · "Regime e parâmetros" da NF-e de devolução de compra (onda 6 do roteiro Devolução V3.2).
// Usado no registro (antes de concluir) e na gaveta (ocorrência concluída sem a nota).
//
// O que a pessoa escolhe aqui são as decisões fiscais da devolução (protótipo devolucao-v3-2.html,
// `renderRegime`, ramo compra): finalidade da compra (CFOP), motivo, como o ST retido volta, se a empresa
// é contribuinte do IPI, estorno de PIS/COFINS (só Lucro Real), acessórios proporcionais e, quando a ligação
// não é certa, qual item da nota do fornecedor é cada linha da compra.
//
// REGRA MESTRE: a tela não calcula imposto. O regime vem do servidor (CRT da empresa/filial) e a conta é a
// prévia (DevolucaoCompraService::previaDaOcorrencia).

import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Upload } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';

export interface ParametrosFiscais {
  finalidade: string;
  motivo: string;
  st_modo: string;
  contribuinte_ipi: boolean;
  estorno_pis_cofins: boolean;
  acessorios: boolean;
  itens_nota: Record<string, number>;
}

export interface ItemDaNota {
  n_item: number;
  codigo: string;
  descricao: string;
  quantidade: number;
  quantidade_texto: string;
  unidade: string;
  valor: number;
  valor_texto: string;
  cst: string;
}

/** Paridade NfeDaDevolucaoCompra::situacaoDaCompra (+ `parametros` na gaveta). */
export interface FiscalCompra {
  situacao: 'sem_nota' | 'sem_xml' | 'com_xml';
  chave: string | null;
  motivo: string | null;
  regime: { crt: number; simples: boolean; lucro_real: boolean; mei: boolean; rotulo: string };
  finalidades: Record<string, string>;
  st_modos: Record<string, string>;
  motivos: string[];
  padrao: ParametrosFiscais;
  itens_nota: ItemDaNota[];
  linhas: { purchase_line_id: number; produto: string }[];
  sugestao: Record<string, number>;
  pela_ordem: boolean;
  tem_st_retido: boolean;
  tem_acessorios: boolean;
  tem_pis: boolean;
  parametros?: ParametrosFiscais;
}

/** Os parâmetros com que a tela abre: os gravados (rascunho/ocorrência) ou o padrão do servidor. */
export function parametrosIniciais(fiscal: FiscalCompra, salvos?: Partial<ParametrosFiscais> | null): ParametrosFiscais {
  const base = { ...fiscal.padrao, ...(fiscal.parametros ?? {}), ...(salvos ?? {}) };
  return { ...base, itens_nota: { ...(base.itens_nota ?? {}) } };
}

function csrf(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/** Envia o XML da NF-e do fornecedor (POST /purchase-return/compra/{id}/xml). */
async function enviarXml(compraId: number, arquivo: File): Promise<{ ok: boolean; mensagem: string; fiscal: FiscalCompra | null }> {
  const corpo = new FormData();
  corpo.append('xml', arquivo);
  try {
    const res = await fetch(`/purchase-return/compra/${compraId}/xml`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
      body: corpo,
    });
    const json = await res.json().catch(() => null);
    const erros = json?.errors ? Object.values(json.errors as Record<string, string[]>).flat() : [];
    return {
      ok: res.ok,
      mensagem: String(json?.mensagem ?? erros[0] ?? (res.ok ? 'XML guardado.' : `Não foi possível guardar o XML (HTTP ${res.status}).`)),
      fiscal: res.ok ? ((json?.fiscal as FiscalCompra) ?? null) : null,
    };
  } catch {
    return { ok: false, mensagem: 'Erro de rede. Tente de novo.', fiscal: null };
  }
}

/** Botão "Importar XML da nota" (compra com NF-e e sem o XML guardado). */
export function ImportarXmlDaNota({ compraId, onGuardado }: { compraId: number; onGuardado: (fiscal: FiscalCompra | null) => void }) {
  const arquivo = useRef<HTMLInputElement>(null);
  const [enviando, setEnviando] = useState(false);

  const escolher = async (f: File | undefined) => {
    if (!f) return;
    setEnviando(true);
    const r = await enviarXml(compraId, f);
    setEnviando(false);
    if (arquivo.current) arquivo.current.value = '';
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    onGuardado(r.fiscal);
  };

  return (
    <>
      <Button type="button" size="sm" variant="outline" disabled={enviando} onClick={() => arquivo.current?.click()} data-contract="nfe-importar-xml">
        <Upload className="size-4" /> Importar XML da nota
      </Button>
      <input ref={arquivo} type="file" accept=".xml,text/xml,application/xml" className="hidden" onChange={(e) => escolher(e.target.files?.[0])} />
    </>
  );
}

const SEM_ESCOLHA = '__auto__';

/**
 * Os campos de "Regime e parâmetros". Controlado: `valor` e `onChange` ficam com quem usa (registro ou
 * gaveta), que manda tudo junto ao concluir ou ao guardar.
 */
export default function ParametrosFiscaisCompra({
  fiscal,
  valor,
  onChange,
  idPrefixo = 'fiscal',
}: {
  fiscal: FiscalCompra;
  valor: ParametrosFiscais;
  onChange: (v: ParametrosFiscais) => void;
  idPrefixo?: string;
}) {
  const muda = <K extends keyof ParametrosFiscais>(campo: K, v: ParametrosFiscais[K]) => onChange({ ...valor, [campo]: v });
  const id = (n: string) => `${idPrefixo}-${n}`;
  const ligar = (linha: number, nItem: string) => {
    const mapa = { ...valor.itens_nota };
    if (nItem === SEM_ESCOLHA) delete mapa[String(linha)];
    else mapa[String(linha)] = Number(nItem);
    muda('itens_nota', mapa);
  };

  return (
    <Stack gap={3} className="text-sm" data-contract="nfe-parametros">
      <Stack gap={0}>
        <span className="text-xs text-muted-foreground">Regime de quem devolve</span>
        <strong data-contract="nfe-regime">{fiscal.regime.rotulo}</strong>
        <span className="text-xs text-muted-foreground">Vem do cadastro fiscal da empresa (CRT). Muda lá, não aqui.</span>
      </Stack>

      <Stack gap={1}>
        <Label htmlFor={id('finalidade')}>Finalidade da compra</Label>
        <Select value={valor.finalidade} onValueChange={(v) => muda('finalidade', v)}>
          <SelectTrigger id={id('finalidade')} className="h-[35px]" data-contract="nfe-finalidade">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {Object.entries(fiscal.finalidades).map(([k, r]) => (
              <SelectItem key={k} value={k}>
                {r}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <span className="text-xs text-muted-foreground">Define o CFOP da devolução: como a entrada foi escriturada.</span>
      </Stack>

      <Stack gap={1}>
        <Label htmlFor={id('motivo')}>Motivo na nota</Label>
        <Input
          id={id('motivo')}
          className="h-[35px]"
          list={id('motivos')}
          value={valor.motivo}
          maxLength={120}
          onChange={(e) => muda('motivo', e.target.value)}
          placeholder="Vai no texto complementar"
        />
        <datalist id={id('motivos')}>
          {fiscal.motivos.map((m) => (
            <option key={m} value={m} />
          ))}
        </datalist>
      </Stack>

      {fiscal.tem_st_retido && (
        <Stack gap={1}>
          <Label htmlFor={id('st')}>ST retido anteriormente</Label>
          <Select value={valor.st_modo} onValueChange={(v) => muda('st_modo', v)}>
            <SelectTrigger id={id('st')} className="h-[35px]" data-contract="nfe-st-modo">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {Object.entries(fiscal.st_modos).map(([k, r]) => (
                <SelectItem key={k} value={k}>
                  {r}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <span className="text-xs text-muted-foreground">O tratamento varia pela UF: confirme com o contador.</span>
        </Stack>
      )}

      <Inline justify="between" gap={2}>
        <Label htmlFor={id('ipi')} className="font-normal">
          A empresa é contribuinte do IPI
        </Label>
        <Switch id={id('ipi')} checked={valor.contribuinte_ipi} onCheckedChange={(v) => muda('contribuinte_ipi', v)} data-contract="nfe-contribuinte-ipi" />
      </Inline>
      <span className="-mt-2 text-xs text-muted-foreground">Não sendo, o IPI da compra volta em "IPI devolvido" (impostoDevol), não no grupo IPI.</span>

      {fiscal.regime.lucro_real && (
        <>
          <Inline justify="between" gap={2}>
            <Label htmlFor={id('pis')} className="font-normal">
              Estornar PIS/COFINS no documento
            </Label>
            <Switch id={id('pis')} checked={valor.estorno_pis_cofins} onCheckedChange={(v) => muda('estorno_pis_cofins', v)} data-contract="nfe-estorno-pis" />
          </Inline>
          <span className="-mt-2 text-xs text-muted-foreground">CST 49 com o valor proporcional. Desligado, o ajuste fica na EFD-Contribuições.</span>
        </>
      )}

      {fiscal.tem_acessorios && (
        <Inline justify="between" gap={2}>
          <Label htmlFor={id('acessorios')} className="font-normal">
            Frete, seguro, outras e desconto proporcionais
          </Label>
          <Switch id={id('acessorios')} checked={valor.acessorios} onCheckedChange={(v) => muda('acessorios', v)} data-contract="nfe-acessorios" />
        </Inline>
      )}

      {fiscal.situacao === 'com_xml' && fiscal.linhas.length > 0 && (
        <Stack gap={1} data-contract="nfe-itens-nota">
          <span className="text-xs font-semibold">Item da nota do fornecedor</span>
          {fiscal.pela_ordem && <span className="text-xs text-warning-fg">Ligados pela ordem: confira cada item.</span>}
          {fiscal.linhas.map((l) => {
            const escolhido = valor.itens_nota[String(l.purchase_line_id)];
            const sugerido = fiscal.sugestao[String(l.purchase_line_id)];
            return (
              <Stack key={l.purchase_line_id} gap={0}>
                <Label htmlFor={id(`item-${l.purchase_line_id}`)} className="text-xs font-normal">
                  {l.produto}
                </Label>
                <Select value={escolhido ? String(escolhido) : SEM_ESCOLHA} onValueChange={(v) => ligar(l.purchase_line_id, v)}>
                  <SelectTrigger id={id(`item-${l.purchase_line_id}`)} className="h-[35px] text-xs">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={SEM_ESCOLHA}>
                      {sugerido ? `Automático: item ${sugerido}` : 'Sem item ligado'}
                    </SelectItem>
                    {fiscal.itens_nota.map((i) => (
                      <SelectItem key={i.n_item} value={String(i.n_item)}>
                        {i.n_item} · {i.descricao} · {i.quantidade_texto} {i.unidade} · {i.valor_texto}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Stack>
            );
          })}
        </Stack>
      )}
    </Stack>
  );
}
