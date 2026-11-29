// Componente REGULADO (ADR 0458 D3 · qms/05 "formulário e envio da confirmação"). Mudança aqui é
// mudança do dispositivo: passa pelo gate dfib-dispositivo-gate com registro CR-DFIB-NNNN, e
// tocar o fluxo de confirmação exige usabilidade somativa (D5 T2). Criado no CR-DFIB-0002.
//
// O questionário do paciente só PRÉ-PREENCHE (D2): cada item nasce sem confirmação; o médico
// confirma ou corrige um a um. O núcleo só calcula quando os 26 estão confirmados, e qualquer
// mudança depois apaga a conta mostrada. A conclusão é do médico, com os diferenciais.
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { FormSection } from '@/Components/ui/form-section';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';

const AREAS = ['Mandíbula esquerda', 'Cintura escapular esquerda', 'Braço esquerdo', 'Antebraço esquerdo', 'Mandíbula direita',
  'Cintura escapular direita', 'Braço direito', 'Antebraço direito', 'Quadril esquerdo', 'Coxa esquerda', 'Perna esquerda',
  'Quadril direito', 'Coxa direita', 'Perna direita', 'Pescoço', 'Parte superior das costas', 'Parte inferior das costas', 'Tórax', 'Abdome'];
const OUTROS = ['Fadiga (0–3)', 'Sono não reparador (0–3)', 'Sintomas cognitivos (0–3)', 'Cefaleia nos últimos 6 meses',
  'Dor ou cólica abdominal baixa nos últimos 6 meses', 'Depressão nos últimos 6 meses', 'Sintomas há 3 meses ou mais'];
const ROTULOS = [...AREAS.map((a) => `Dor: ${a}`), ...OUTROS];
const maxDo = (n: number) => (n >= 20 && n <= 22 ? 3 : 1);
const opcoes = (n: number) => Array.from({ length: maxDo(n) + 1 }, (_, i) => ({ value: String(i), label: n <= 19 || n >= 23 ? (i ? 'Sim' : 'Não') : String(i) }));

export interface Conta { versao: string; wpi: number; sss: number; regioes_com_dor: number; criterio_wpi_sss: boolean; dor_generalizada: boolean; sintomas_3_meses: boolean; criterios_acr2016_atendidos: boolean }
type Item = { valor: string; confirmado: boolean };
interface Props {
  avaliacaoId: number;
  itensPaciente: Record<string, number | null>;
  diferenciais: { chave: string; rotulo: string }[];
  conta: Conta | null;
  versao: string;
  fraseApoio: string;
  erros: Record<string, string | undefined>;
}

const VAZIO: Item = { valor: '', confirmado: false };

export default function ConfirmacaoItens({ avaliacaoId, itensPaciente, diferenciais, conta, versao, fraseApoio, erros }: Props) {
  const paciente = (n: number) => itensPaciente[String(n)] ?? null;
  const [itens, setItens] = useState<Record<number, Item>>(() => Object.fromEntries(ROTULOS.map((_, i) => {
    const p = paciente(i + 1);
    return [i + 1, { valor: p === null ? '' : String(p), confirmado: false }];
  })));
  const item = (n: number): Item => itens[n] ?? VAZIO;
  const [contaValida, setContaValida] = useState(conta !== null);
  const [dif, setDif] = useState<Record<string, string>>({});
  const [outros, setOutros] = useState('');
  const [decisao, setDecisao] = useState('');
  const [motivo, setMotivo] = useState('');
  const pendentes = useMemo(() => ROTULOS.map((_, i) => i + 1).filter((n) => !(itens[n] ?? VAZIO).confirmado || (itens[n] ?? VAZIO).valor === ''), [itens]);
  const mudar = (n: number, parcial: Partial<Item>) => { setItens((s) => ({ ...s, [n]: { ...(s[n] ?? VAZIO), ...parcial } })); setContaValida(false); };
  const payload = () => ({ itens: Object.fromEntries(Object.entries(itens).map(([n, it]) => [n, { valor: it.valor === '' ? null : Number(it.valor), confirmado: it.confirmado }])) });
  const url = (acao: string) => `/diagnostico-fibro/avaliacoes/${avaliacaoId}/${acao}`;
  const conferir = () => router.post(url('conferir'), payload(), { preserveState: true, preserveScroll: true, onSuccess: () => setContaValida(true) });
  const registrar = () => router.post(url('registro'), { ...payload(), diferenciais: dif, outros, decisao, motivo }, { preserveScroll: true });
  const mostra = contaValida && conta !== null;

  return (
    <div data-dfib-regulado="confirmacao" className="flex flex-col gap-4">
      <p className="text-sm text-muted-foreground">{fraseApoio} Versão do cálculo: {versao}.</p>
      <FormSection title="Itens do critério ACR 2016" count={`${ROTULOS.length - pendentes.length} de ${ROTULOS.length} confirmados`}>
        <ol className="flex flex-col divide-y">
          {ROTULOS.map((rotulo, i) => {
            const n = i + 1; const it = item(n); const p = paciente(n);
            const corrigido = it.valor !== '' && (p === null || String(p) !== it.valor);
            return (
              <li key={n} data-item={n} className="flex flex-wrap items-center gap-3 py-2">
                <span className="w-8 text-xs text-muted-foreground">{n}</span>
                <span className="min-w-56 flex-1 text-sm">{rotulo}</span>
                <span className="w-36 text-xs text-muted-foreground">Paciente: {p === null ? 'sem resposta' : opcoes(n)[p]?.label}</span>
                <Segmented value={it.valor} onValueChange={(v) => v !== '' && mudar(n, { valor: v })} options={opcoes(n)} aria-label={`Valor confirmado do item ${n}`} />
                <span className="flex items-center gap-2 text-sm">
                  <Checkbox id={`dfib-confirma-${n}`} checked={it.confirmado} disabled={it.valor === ''} onCheckedChange={(c) => mudar(n, { confirmado: c === true })} aria-label={`Confirmar item ${n}`} />
                  <label htmlFor={`dfib-confirma-${n}`}>Confirmado</label>
                </span>
                {corrigido && <Badge variant="outline">corrigido pelo médico</Badge>}
              </li>
            );
          })}
        </ol>
        {pendentes.length > 0 && <p role="status" className="text-sm">Falta confirmar: item {pendentes[0]} ({ROTULOS[(pendentes[0] ?? 1) - 1]}){pendentes.length > 1 ? ` e mais ${pendentes.length - 1}` : ''}.</p>}
        {erros.itens && <p role="alert" className="text-sm text-destructive">{erros.itens}</p>}
        <div className="flex justify-end"><Button variant="cowork-primary" disabled={pendentes.length > 0} onClick={conferir}>Calcular com os itens confirmados</Button></div>
      </FormSection>

      {mostra && conta && (
        <FormSection title="Conta do núcleo (sugestão — a decisão é do médico)" data-dfib-conta>
          <ul className="grid gap-1 text-sm">
            <li>WPI (índice de dor generalizada): <strong>{conta.wpi}</strong> de 19</li>
            <li>SSS (gravidade dos sintomas): <strong>{conta.sss}</strong> de 12</li>
            <li>Limiar WPI/SSS [(WPI ≥ 7 e SSS ≥ 5) ou (WPI 4–6 e SSS ≥ 9)]: {conta.criterio_wpi_sss ? 'atendido' : 'não atendido'}</li>
            <li>Dor generalizada (≥ 4 de 5 regiões; regiões com dor: {conta.regioes_com_dor}): {conta.dor_generalizada ? 'atendida' : 'não atendida'}</li>
            <li>Sintomas há 3 meses ou mais: {conta.sintomas_3_meses ? 'sim' : 'não'}</li>
            <li>Verificação dos critérios ACR 2016: <strong>{conta.criterios_acr2016_atendidos ? 'atendidos' : 'não atendidos'}</strong> · versão {conta.versao}</li>
          </ul>
        </FormSection>
      )}

      {mostra && (
        <FormSection title="Conclusão do médico">
          <p className="text-sm">Diagnósticos diferenciais considerados:</p>
          {diferenciais.map((d) => (
            <div key={d.chave} className="flex items-center gap-3 text-sm">
              <span className="min-w-56">{d.rotulo}</span>
              <Segmented value={dif[d.chave] ?? ''} onValueChange={(v) => v && setDif((s) => ({ ...s, [d.chave]: v }))}
                options={[{ value: 'excluido', label: 'Excluído' }, { value: 'nao_excluido', label: 'Não excluído' }]} aria-label={d.rotulo} />
            </div>
          ))}
          <Textarea value={outros} onChange={(e) => setOutros(e.target.value)} placeholder="Outros diferenciais considerados (opcional)" />
          {erros.diferenciais && <p role="alert" className="text-sm text-destructive">{erros.diferenciais}</p>}
          <Segmented value={decisao} onValueChange={(v) => v && setDecisao(v)} aria-label="Decisão do médico"
            options={[{ value: 'concorda', label: 'Concordo com a verificação' }, { value: 'discorda', label: 'Discordo da verificação' }]} />
          {decisao === 'discorda' && <Textarea value={motivo} onChange={(e) => setMotivo(e.target.value)} placeholder="Motivo da discordância (obrigatório)" />}
          {(erros.decisao || erros.motivo || erros.registro) && <p role="alert" className="text-sm text-destructive">{erros.decisao ?? erros.motivo ?? erros.registro}</p>}
          <div className="flex justify-end"><Button variant="cowork-primary" onClick={registrar}>Registrar conclusão</Button></div>
        </FormSection>
      )}
    </div>
  );
}
