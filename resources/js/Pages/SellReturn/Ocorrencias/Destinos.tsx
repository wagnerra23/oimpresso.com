// SellReturn/Ocorrencias/Destinos — configuração "motivo → depósito" da devolução de venda
// (/vendas/devolucoes/configuracao). ADR 0465 decisão 6; onda 1, passo 3.
//
// Cada motivo do item aponta para um depósito (um local da empresa) ou para Perdas. "Local da
// venda" é o padrão: a mercadoria volta para onde saiu. Vale para as devoluções registradas daqui
// em diante; as já gravadas guardam o destino de cada item. Só configuração: não mexe em estoque.
// O protótipo traz o mapa fixo (MOTIVOS_ITEM); a empresa troca aqui.
// Onda 3 (2026-12-08): a validade do "Crédito do cliente com validade" (meses, padrão 6) também
// é configurada aqui; vale para os créditos dados daqui em diante.
// Refs: Destinos.charter.md · Destinos.casos.md (UC-DVDES-*) · ADR 0465 · ADR 0093

import { useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { SecaoDevolucao } from '../_components/secao';
import { enviar } from './_components/ocorrencia';

interface Motivo {
  codigo: string;
  rotulo: string;
  destino_tipo: 'estoque' | 'perda';
  destino_location_id: number | null;
  padrao_tipo: string;
}

interface Props {
  motivos: Motivo[];
  locais: { id: number; nome: string }[];
  /** Validade, em meses, do crédito do cliente dado na devolução (onda 3). */
  credito_meses: number;
  /** Prazo, em dias da venda, da troca por desistência; null = sem prazo (onda 4). */
  troca_dias: number | null;
  /** Limite da aprovação por valor (alçada); null = sem aprovação (onda 5). */
  alcada_valor: number | null;
  /** Inspeção obrigatória no recebimento (onda 5). */
  inspecao_obrigatoria: boolean;
}

const LOCAL_DA_VENDA = 'venda';
const PERDA = 'perda';

const valorDe = (m: Motivo): string =>
  m.destino_tipo === 'perda' ? PERDA : m.destino_location_id ? `loc:${m.destino_location_id}` : LOCAL_DA_VENDA;

export default function OcorrenciaDestinos({ motivos, locais, credito_meses, troca_dias, alcada_valor, inspecao_obrigatoria }: Props) {
  const [valores, setValores] = useState<Record<string, string>>(() => Object.fromEntries(motivos.map((m) => [m.codigo, valorDe(m)])));
  const [meses, setMeses] = useState(String(credito_meses));
  const [mesesSalvos, setMesesSalvos] = useState(credito_meses);
  const [salvando, setSalvando] = useState(false);
  const mesesNum = Number(meses);
  const mesesOk = Number.isInteger(mesesNum) && mesesNum >= 1 && mesesNum <= 60;
  const [prazo, setPrazo] = useState(troca_dias === null ? '' : String(troca_dias));
  const [prazoSalvo, setPrazoSalvo] = useState<number | null>(troca_dias);
  const prazoNum = prazo.trim() === '' ? null : Number(prazo);
  const prazoOk = prazoNum === null || (Number.isInteger(prazoNum) && prazoNum >= 1 && prazoNum <= 365);
  const [alcada, setAlcada] = useState(alcada_valor === null ? '' : String(alcada_valor));
  const [alcadaSalva, setAlcadaSalva] = useState<number | null>(alcada_valor);
  const alcadaNum = alcada.trim() === '' ? null : Number(alcada.replace(',', '.'));
  const alcadaOk = alcadaNum === null || (Number.isFinite(alcadaNum) && alcadaNum > 0);
  const [inspecao, setInspecao] = useState(inspecao_obrigatoria);
  const [inspecaoSalva, setInspecaoSalva] = useState(inspecao_obrigatoria);
  const mudou =
    motivos.some((m) => valores[m.codigo] !== valorDe(m)) ||
    (mesesOk && mesesNum !== mesesSalvos) ||
    (prazoOk && prazoNum !== prazoSalvo) ||
    (alcadaOk && alcadaNum !== alcadaSalva) ||
    inspecao !== inspecaoSalva;

  const salvar = async () => {
    setSalvando(true);
    const regras = motivos.map((m) => {
      const v = valores[m.codigo] ?? LOCAL_DA_VENDA;
      return {
        motivo: m.codigo,
        destino_tipo: v === PERDA ? 'perda' : 'estoque',
        destino_location_id: v.startsWith('loc:') ? Number(v.slice(4)) : null,
      };
    });
    const r = await enviar<{
      motivos: Motivo[];
      credito_meses: number;
      troca_dias: number | null;
      alcada_valor: number | null;
      inspecao_obrigatoria: boolean;
    }>('/vendas/devolucoes/configuracao', 'PUT', {
      regras,
      credito_meses: mesesNum,
      troca_dias: prazoNum,
      alcada_valor: alcadaNum,
      inspecao_obrigatoria: inspecao,
    });
    setSalvando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    setValores(Object.fromEntries(r.dados.motivos.map((m) => [m.codigo, valorDe(m)])));
    setMesesSalvos(r.dados.credito_meses);
    setMeses(String(r.dados.credito_meses));
    setPrazoSalvo(r.dados.troca_dias);
    setPrazo(r.dados.troca_dias === null ? '' : String(r.dados.troca_dias));
    setAlcadaSalva(r.dados.alcada_valor);
    setAlcada(r.dados.alcada_valor === null ? '' : String(r.dados.alcada_valor));
    setInspecaoSalva(r.dados.inspecao_obrigatoria);
    setInspecao(r.dados.inspecao_obrigatoria);
    toast.success(r.mensagem);
  };

  return (
    <>
      <Head title="Motivo → depósito" />
      <div data-contract="cabecalho">
        <PageHeader
          title="Motivo → depósito"
          subtitle="Para onde vai o item devolvido, conforme o motivo. Vale para as próximas devoluções."
          actions={
            <Button asChild variant="outline">
              <Link href="/vendas/devolucoes">Voltar às devoluções</Link>
            </Button>
          }
        />
      </div>

      <div className="mt-4 max-w-3xl">
        <SecaoDevolucao data-contract="regras" titulo="Depósito por motivo" sub="Perdas: entra no estoque e sai num ajuste de perda. Outro local: entra no local da venda e é transferido." semPadding>
          <table className="w-full text-[13px]" aria-label="Depósito de cada motivo de devolução">
            <thead>
              <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
                <th className="px-3 py-2">Motivo</th>
                <th className="px-3 py-2">Depósito</th>
              </tr>
            </thead>
            <tbody>
              {motivos.map((m) => (
                <tr key={m.codigo} className="border-b border-[var(--border-2)]" data-contract="regra">
                  <td className="px-3 py-2">
                    <Stack gap={0}>
                      <strong>{m.rotulo}</strong>
                      <span className="text-xs text-muted-foreground">Padrão: {m.padrao_tipo === 'perda' ? 'Perdas' : 'local da venda'}</span>
                    </Stack>
                  </td>
                  <td className="px-3 py-2">
                    <Select value={valores[m.codigo] ?? LOCAL_DA_VENDA} onValueChange={(v) => setValores((x) => ({ ...x, [m.codigo]: v }))}>
                      <SelectTrigger className="h-[35px] w-64" aria-label={`Depósito para ${m.rotulo}`}>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value={LOCAL_DA_VENDA}>Local da venda</SelectItem>
                        {locais.map((l) => (
                          <SelectItem key={l.id} value={`loc:${l.id}`}>
                            {l.nome}
                          </SelectItem>
                        ))}
                        <SelectItem value={PERDA}>Perdas</SelectItem>
                      </SelectContent>
                    </Select>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </SecaoDevolucao>
        <div className="mt-4">
        <SecaoDevolucao data-contract="credito" titulo="Crédito do cliente" sub="Validade do crédito dado na devolução. Vale para os créditos dados daqui em diante; o vale-troca não vence.">
          <Stack gap={1}>
            <Label htmlFor="credito-meses">Validade do crédito do cliente (meses)</Label>
            <Input
              id="credito-meses"
              type="number"
              min={1}
              max={60}
              step={1}
              className="h-[35px] w-32"
              value={meses}
              onChange={(e) => setMeses(e.target.value)}
              aria-invalid={!mesesOk}
            />
            {!mesesOk && <span className="text-xs text-destructive">Informe de 1 a 60 meses.</span>}
          </Stack>
        </SecaoDevolucao>
        </div>
        <div className="mt-4">
          <SecaoDevolucao
            data-contract="prazo-troca"
            titulo="Prazo da troca"
            sub="Até quantos dias da venda a loja aceita troca por desistência. Defeito e os outros motivos não têm este prazo. Fora dele, só o administrador conclui."
          >
            <Stack gap={1}>
              <Label htmlFor="troca-dias">Prazo da troca por desistência (dias)</Label>
              <Input
                id="troca-dias"
                type="number"
                min={1}
                max={365}
                step={1}
                placeholder="Sem prazo"
                className="h-[35px] w-32"
                value={prazo}
                onChange={(e) => setPrazo(e.target.value)}
                aria-invalid={!prazoOk}
              />
              {!prazoOk && <span className="text-xs text-destructive">Informe de 1 a 365 dias, ou deixe vazio para não ter prazo.</span>}
            </Stack>
          </SecaoDevolucao>
        </div>
        <div className="mt-4">
          <SecaoDevolucao
            data-contract="alcada"
            titulo="Aprovação por valor"
            sub="Devolução acima deste valor só é concluída depois de aprovada pelo administrador ou por quem tem a permissão de aprovar devoluções. Vazio: sem aprovação."
          >
            <Stack gap={1}>
              <Label htmlFor="alcada-valor">Pedir aprovação acima de</Label>
              <Input
                id="alcada-valor"
                type="number"
                min={0.01}
                step={0.01}
                placeholder="Sem aprovação"
                className="h-[35px] w-40"
                value={alcada}
                onChange={(e) => setAlcada(e.target.value)}
                aria-invalid={!alcadaOk}
              />
              {!alcadaOk && <span className="text-xs text-destructive">Informe um valor maior que zero, ou deixe vazio para não pedir aprovação.</span>}
            </Stack>
          </SecaoDevolucao>
        </div>
        <div className="mt-4">
          <SecaoDevolucao
            data-contract="inspecao"
            titulo="Inspeção no recebimento"
            sub="Quem recebe a mercadoria dá o laudo de cada item: Conforme, Avariado (vai para Perdas) ou Sem defeito constatado."
          >
            <Inline gap={2} align="center">
              <Checkbox id="inspecao-obrigatoria" checked={inspecao} onCheckedChange={(v) => setInspecao(v === true)} />
              <Label htmlFor="inspecao-obrigatoria">Inspeção obrigatória: nenhum item volta sem laudo</Label>
            </Inline>
          </SecaoDevolucao>
        </div>
        <Inline justify="end" gap={2} className="mt-3">
          <Button onClick={salvar} disabled={!mudou || !mesesOk || !prazoOk || !alcadaOk || salvando} data-contract="salvar">
            Salvar destinos
          </Button>
        </Inline>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
OcorrenciaDestinos.layout = (page: ReactNode) => (
  <AppShellV2 title="Motivo → depósito" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções', href: '/vendas/devolucoes' }, { label: 'Motivo → depósito' }]}>{page}</AppShellV2>
);
