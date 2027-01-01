// Funções da nota por empresa (FuncoesDoFiscal). Todas nascem desligadas; sem nenhuma ligada a nota não muda.
import { useForm } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

export interface FuncoesFiscais {
  lista: { chave: string; texto: string; ligada: boolean }[];
  tributosPct: number;
  pedidoCampo: string;
  autorizados: string[];
  simplesAnexo: string;
  simplesRbt12: number;
  spedAtividade: string;
  spedPerfil?: string;
  difalCompraBase?: string;
  spedCodReceita: string;
  spedSaldoCredor: number;
  aviso: { url: string; segredo: string };
}

const CAMPOS: Record<string, string> = {
  ref_no: 'Referência da venda',
  custom_field_1: 'Campo livre 1 da venda',
  custom_field_2: 'Campo livre 2 da venda',
  custom_field_3: 'Campo livre 3 da venda',
  custom_field_4: 'Campo livre 4 da venda',
};

export default function FuncoesDaNota({ funcoes }: { funcoes: FuncoesFiscais }) {
  const form = useForm({
    ligadas: funcoes.lista.filter((f) => f.ligada).map((f) => f.chave),
    tributos_pct: String(funcoes.tributosPct || ''),
    pedido_campo: funcoes.pedidoCampo,
    autorizados: funcoes.autorizados.join(', '),
    simples_anexo: funcoes.simplesAnexo,
    simples_rbt12: String(funcoes.simplesRbt12 || ''),
    sped_atividade: funcoes.spedAtividade,
    difal_compra_base: funcoes.difalCompraBase ?? 'dupla',
    sped_perfil: funcoes.spedPerfil ?? 'A',
    sped_cod_receita: funcoes.spedCodReceita,
    sped_saldo_credor: String(funcoes.spedSaldoCredor || ''),
    aviso_url: funcoes.aviso.url,
  });
  const ligada = (chave: string) => form.data.ligadas.includes(chave);
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/fiscal/config/funcoes', {
      preserveScroll: true,
      onSuccess: () => toast.success('Funções da nota salvas.', { id: 'Funções da nota salvas.' }),
      onError: (err) => toast.error(Object.values(err)[0] || 'Não foi possível salvar.'),
    });
  };

  return (
    <section className="fx-cert-card" style={{ marginBottom: 14 }} data-contract="fiscal-config-funcoes">
      <h3>
        <SlidersHorizontal size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
        Funções da nota
      </h3>
      <p className="lead">Ligue só o que a empresa usa. O que está desligado não muda a nota.</p>
      <Stack asChild gap={3} className="max-w-xl"><form onSubmit={salvar}>
        {funcoes.lista.map((f) => (
          <Stack key={f.chave} gap={2}>
            <Inline gap={3} align="start">
              <Switch
                id={`funcao-${f.chave}`}
                checked={ligada(f.chave)}
                onCheckedChange={(v) =>
                  form.setData('ligadas', v ? [...form.data.ligadas, f.chave] : form.data.ligadas.filter((c) => c !== f.chave))
                }
              />
              <Label htmlFor={`funcao-${f.chave}`} className="font-normal leading-snug">{f.texto}</Label>
            </Inline>
            {f.chave === 'tributos' && ligada('tributos') && (
              <div>
                <Label htmlFor="tributos_pct" className="text-xs">Percentual informado pelo contador (Simples e MEI)</Label>
                <Input id="tributos_pct" type="number" step="0.01" min={0} max={100} value={form.data.tributos_pct}
                  onChange={(e) => form.setData('tributos_pct', e.target.value)} placeholder="Vazio: soma o imposto da própria nota" />
              </div>
            )}
            {f.chave === 'pedido' && ligada('pedido') && (
              <div>
                <Label htmlFor="pedido_campo" className="text-xs">Onde a venda guarda o pedido do cliente</Label>
                <Select value={form.data.pedido_campo} onValueChange={(v) => form.setData('pedido_campo', v)}>
                  <SelectTrigger id="pedido_campo"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    {Object.entries(CAMPOS).map(([v, t]) => <SelectItem key={v} value={v}>{t}</SelectItem>)}
                  </SelectContent>
                </Select>
              </div>
            )}
            {f.chave === 'difal_compra' && ligada('difal_compra') && (
              <div>
                <Label htmlFor="difal_compra_base" className="text-xs">Como o seu estado calcula, segundo o contador</Label>
                <Select value={form.data.difal_compra_base} onValueChange={(v) => form.setData('difal_compra_base', v)}>
                  <SelectTrigger id="difal_compra_base"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="dupla">Com o imposto por dentro (lei federal)</SelectItem>
                    <SelectItem value="unica">Só a diferença de alíquota sobre a nota</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            )}
            {f.chave === 'sped_das_notas' && ligada('sped_das_notas') && (
              <Stack gap={2}>
                <div>
                  <Label htmlFor="sped_atividade" className="text-xs">O que a empresa faz com o que compra</Label>
                  <Select value={form.data.sped_atividade} onValueChange={(v) => form.setData('sped_atividade', v)}>
                    <SelectTrigger id="sped_atividade"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value="revenda">Revende</SelectItem>
                      <SelectItem value="industria">Usa na produção</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
                <div>
                  <Label htmlFor="sped_cod_receita" className="text-xs">Código de receita da guia do ICMS, do contador</Label>
                  <Input id="sped_cod_receita" value={form.data.sped_cod_receita} onChange={(e) => form.setData('sped_cod_receita', e.target.value)} />
                </div>
                <div>
                  <Label htmlFor="sped_saldo_credor" className="text-xs">Crédito de ICMS que sobrou do mês anterior</Label>
                  <Input id="sped_saldo_credor" type="number" step="0.01" min={0} value={form.data.sped_saldo_credor}
                    onChange={(e) => form.setData('sped_saldo_credor', e.target.value)} />
                </div>
              </Stack>
            )}
            {f.chave === 'aviso_nota' && ligada('aviso_nota') && (
              <Stack gap={2}>
                <div>
                  <Label htmlFor="aviso_url" className="text-xs">Endereço que recebe o aviso (https)</Label>
                  <Input id="aviso_url" value={form.data.aviso_url} onChange={(e) => form.setData('aviso_url', e.target.value)} />
                  {form.errors.aviso_url && <p role="alert" className="text-xs text-destructive-fg">{form.errors.aviso_url}</p>}
                </div>
                {funcoes.aviso.segredo && (
                  <p className="text-xs text-muted-foreground">
                    Segredo para o outro sistema conferir a assinatura: <code>{funcoes.aviso.segredo}</code>
                  </p>
                )}
              </Stack>
            )}
            {f.chave === 'autorizados' && ligada('autorizados') && (
              <div>
                <Label htmlFor="autorizados" className="text-xs">CNPJ ou CPF, separados por vírgula (até 10)</Label>
                <Input id="autorizados" value={form.data.autorizados} onChange={(e) => form.setData('autorizados', e.target.value)} />
              </div>
            )}
          </Stack>
        ))}
        <Stack gap={2} data-contract="fiscal-config-simples">
          <p className="text-xs text-muted-foreground">Simples Nacional: o Financeiro calcula o DAS com estes dados; sem a receita, usa 6%. Eles não mudam a nota com a função do Simples desligada.</p>
          <div>
            <Label htmlFor="simples_anexo" className="text-xs">Anexo do Simples, conforme o contador</Label>
            <Select value={form.data.simples_anexo} onValueChange={(v) => form.setData('simples_anexo', v)}>
              <SelectTrigger id="simples_anexo"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="I">Anexo I, comércio</SelectItem>
                <SelectItem value="II">Anexo II, indústria</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div>
            <Label htmlFor="simples_rbt12" className="text-xs">Receita dos últimos 12 meses, informada pelo contador</Label>
            <Input id="simples_rbt12" type="number" step="0.01" min={0} max={4800000} value={form.data.simples_rbt12}
              onChange={(e) => form.setData('simples_rbt12', e.target.value)} placeholder="Vazio: soma as vendas do sistema" />
          </div>
        </Stack>
        <div data-contract="fiscal-config-sped-perfil">
          <Label htmlFor="sped_perfil" className="text-xs">Perfil do SPED, conforme o contador</Label>
          <Select value={form.data.sped_perfil} onValueChange={(v) => form.setData('sped_perfil', v)}>
            <SelectTrigger id="sped_perfil"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="A">Perfil A (o padrão, sem enquadramento do estado)</SelectItem>
              <SelectItem value="B">Perfil B</SelectItem>
            </SelectContent>
          </Select>
          <p className="text-xs text-muted-foreground">O estado define o perfil da empresa. Com NF-e e NFC-e, só muda a letra na abertura do arquivo.</p>
        </div>
        {Object.values(form.errors)[0] && <small role="alert" className="text-destructive">{Object.values(form.errors)[0]}</small>}
        <div>
          <Button type="submit" variant="cowork-primary" disabled={form.processing || !form.isDirty}>Salvar funções</Button>
        </div>
      </form></Stack>
    </section>
  );
}
