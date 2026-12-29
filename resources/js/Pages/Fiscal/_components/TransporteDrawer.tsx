// TransporteDrawer — "Novo MDF-e" e "Novo CT-e" da tela Fiscal/Transporte (US-FISCAL-029).
// Grava RASCUNHO: o servidor confere que cada nota e cada contato são da empresa da sessão.
// Quem transmite é a lista, com confirmação (TransporteAcoes); aqui o botão é "Salvar rascunho".
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import { useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { btnProps } from '../_lib/botao-fiscal';
import DrawerBase from './_shared/DrawerBase';

export interface NotaSemMdfe { id: number; numero: number; serie: string; cliente: string; destino: string; uf_destino: string | null }

export interface CadastroDoTransporte { simples: boolean; rntrc: string | null; rodados: Record<string, string>; carrocerias: Record<string, string>; csts: Record<string, string> }

function Lista({ id, valor, opcoes, onChange }: { id: string; valor: string; opcoes: Record<string, string>; onChange: (v: string) => void }) {
  return (
    <Select value={valor} onValueChange={onChange}>
      <SelectTrigger id={id}><SelectValue placeholder="escolher" /></SelectTrigger>
      <SelectContent>{Object.entries(opcoes).sort(([a], [b]) => a.localeCompare(b)).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}</SelectContent>
    </Select>
  );
}

function Campo({ id, label, erro, children, cheio }: { id: string; label: string; erro?: string; children: ReactNode; cheio?: boolean }) {
  return (
    <div className={`flex flex-col gap-1 ${cheio ? 'col-span-full' : ''}`}>
      <label htmlFor={id} className="text-[length:var(--fs-2)] text-[var(--fx-text-dim)]">{label}</label>
      {children}
      {erro && <small role="alert" className="text-[var(--color-destructive)]">{erro}</small>}
    </div>
  );
}

const grade = 'grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-[10px]';
const ufs = (s: string) => s.split(/[\s,;]+/).map((u) => u.trim().toUpperCase()).filter(Boolean);

function FormMdfe({ notas, cadastro, onClose }: { notas: NotaSemMdfe[]; cadastro?: CadastroDoTransporte; onClose: () => void }) {
  const f = useForm({
    nfe_ids: notas.map((n) => n.id), uf_carregamento: '', municipio_carregamento: '', percurso: '',
    uf_descarregamento: notas[0]?.uf_destino ?? '', placa: '', tara_kg: '', condutor_nome: '', condutor_cpf: '', peso_bruto_kg: '',
    tipo_rodado: '05', tipo_carroceria: '02',
  });
  const alterna = (id: number) =>
    f.setData('nfe_ids', f.data.nfe_ids.includes(id) ? f.data.nfe_ids.filter((x) => x !== id) : [...f.data.nfe_ids, id]);
  const salvar = () => {
    f.transform((d) => ({
      ...d, ufs_percurso: ufs(d.percurso), tara_kg: Number(d.tara_kg) || 0,
      // Peso vai com ponto e no máximo 3 casas (parser pt-BR no servidor não vê vírgula).
      peso_bruto_kg: Math.round(parseDecimalPtBR(d.peso_bruto_kg) * 1000) / 1000,
    }));
    f.post('/fiscal/transporte/mdfe', { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Corpo titulo="Novo MDF-e" sub="Manifesto da carga própria · modal rodoviário" onClose={onClose}
      acao={<Button type="button" {...btnProps('primary')} disabled={f.processing || f.data.nfe_ids.length === 0} onClick={salvar}>Salvar rascunho</Button>}>
      <section className="fx-drawer-sec">
        <h4>Notas da carga</h4>
        {notas.length === 0 ? <p className="text-[var(--fx-text-dim)]">Nenhuma NF-e autorizada com entrega fora do município nos últimos 30 dias.</p> : (
          <Stack asChild gap={1}><ul>{notas.map((n) => (
            <li key={n.id}>
              <Inline asChild gap={2}><label>
                <Checkbox checked={f.data.nfe_ids.includes(n.id)} onCheckedChange={() => alterna(n.id)} aria-label={`NF-e ${n.numero}`} />
                <b>NF-e {n.numero} · {n.cliente}</b><span className="text-[var(--fx-text-dim)]">{n.destino || 'sem cidade no cadastro'}</span>
              </label></Inline>
            </li>))}</ul></Stack>
        )}
        {f.errors.nfe_ids && <small role="alert" className="text-[var(--color-destructive)]">{f.errors.nfe_ids}</small>}
        <small className="text-[var(--fx-text-mute)]">Só aparecem NF-e autorizadas, com entrega fora do município e sem MDF-e aberto.</small>
      </section>
      <section className="fx-drawer-sec"><h4>Percurso</h4><div className={grade}>
        <Campo id="tx-ufc" label="UF de carregamento" erro={f.errors.uf_carregamento}><Input id="tx-ufc" maxLength={2} value={f.data.uf_carregamento} onChange={(e) => f.setData('uf_carregamento', e.target.value.toUpperCase())} /></Campo>
        <Campo id="tx-munc" label="Município de carregamento" erro={f.errors.municipio_carregamento}><Input id="tx-munc" value={f.data.municipio_carregamento} onChange={(e) => f.setData('municipio_carregamento', e.target.value)} /></Campo>
        <Campo id="tx-perc" label="UFs de passagem"><Input id="tx-perc" placeholder="nenhuma" value={f.data.percurso} onChange={(e) => f.setData('percurso', e.target.value)} /></Campo>
        <Campo id="tx-ufd" label="UF de descarregamento" erro={f.errors.uf_descarregamento}><Input id="tx-ufd" maxLength={2} value={f.data.uf_descarregamento} onChange={(e) => f.setData('uf_descarregamento', e.target.value.toUpperCase())} /></Campo>
      </div></section>
      <section className="fx-drawer-sec"><h4>Veículo e condutor</h4><div className={grade}>
        <Campo id="tx-placa" label="Placa" erro={f.errors.placa}><Input id="tx-placa" value={f.data.placa} onChange={(e) => f.setData('placa', e.target.value.toUpperCase())} /></Campo>
        <Campo id="tx-tara" label="Tara (kg)" erro={f.errors.tara_kg}><Input id="tx-tara" inputMode="numeric" value={f.data.tara_kg} onChange={(e) => f.setData('tara_kg', e.target.value.replace(/\D/g, ''))} /></Campo>
        {cadastro && <Campo id="tx-rod" label="Veículo" erro={f.errors.tipo_rodado}><Lista id="tx-rod" valor={f.data.tipo_rodado} opcoes={cadastro.rodados} onChange={(v) => f.setData('tipo_rodado', v)} /></Campo>}
        {cadastro && <Campo id="tx-car" label="Carroceria" erro={f.errors.tipo_carroceria}><Lista id="tx-car" valor={f.data.tipo_carroceria} opcoes={cadastro.carrocerias} onChange={(v) => f.setData('tipo_carroceria', v)} /></Campo>}
        <Campo id="tx-cond" label="Condutor" erro={f.errors.condutor_nome}><Input id="tx-cond" value={f.data.condutor_nome} onChange={(e) => f.setData('condutor_nome', e.target.value)} /></Campo>
        <Campo id="tx-cpf" label="CPF do condutor" erro={f.errors.condutor_cpf}><Input id="tx-cpf" inputMode="numeric" value={f.data.condutor_cpf} onChange={(e) => f.setData('condutor_cpf', e.target.value)} /></Campo>
        <Campo id="tx-peso" label="Peso bruto da carga (kg)" erro={f.errors.peso_bruto_kg}><Input id="tx-peso" inputMode="decimal" value={f.data.peso_bruto_kg} onChange={(e) => f.setData('peso_bruto_kg', e.target.value)} /></Campo>
        <Campo id="tx-emit" label="Tipo de emitente"><Input id="tx-emit" value="Carga própria" readOnly /></Campo>
      </div></section>
      <dl className="fx-kv"><dt>Notas</dt><dd>{f.data.nfe_ids.length}</dd></dl>
    </Corpo>
  );
}

function FormCte({ cadastro, onClose }: { cadastro?: CadastroDoTransporte; onClose: () => void }) {
  const f = useForm({
    tomador: 'remetente', remetente_contact_id: 0, destinatario_contact_id: 0, cfop: '5353',
    municipio_inicio: '', municipio_fim: '', produto_predominante: '', valor_carga: '', chave_nfe_44: '',
    expedidor_contact_id: 0, recebedor_contact_id: 0, valor_prestacao: '', peso_kg: '', rntrc: cadastro?.rntrc ?? '', cst_icms: '', aliquota_icms: '',
  });
  const outro = f.data.tomador === 'expedidor' || f.data.tomador === 'recebedor' ? (`${f.data.tomador}_contact_id` as const) : null;
  const decimal = (v: string, casas: number) => (v.trim() === '' ? null : parseDecimalPtBR(v).toFixed(casas));
  const salvar = () => {
    // Valor com ponto e 2 casas: o parser pt-BR não pode receber float ambíguo (regra de valor).
    f.transform((d) => ({ ...d, valor_carga: parseDecimalPtBR(d.valor_carga).toFixed(2), chave_nfe_44: d.chave_nfe_44.replace(/\D/g, '') || null,
      expedidor_contact_id: d.expedidor_contact_id || null, recebedor_contact_id: d.recebedor_contact_id || null, valor_prestacao: decimal(d.valor_prestacao, 2), peso_kg: decimal(d.peso_kg, 3),
      rntrc: d.rntrc || null, cst_icms: d.cst_icms || null, aliquota_icms: d.cst_icms === '00' ? decimal(d.aliquota_icms, 2) : null }));
    f.post('/fiscal/transporte/cte', { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Corpo titulo="Novo CT-e" sub="Conhecimento de transporte · modelo 57 · rodoviário" onClose={onClose}
      acao={<Button type="button" {...btnProps('primary')} disabled={f.processing} onClick={salvar}>Salvar rascunho</Button>}>
      <section className="fx-drawer-sec"><h4>Partes</h4><div className={grade}>
        <Campo id="tx-rem" label="Remetente" erro={f.errors.remetente_contact_id}>
          <CustomerSearchAutocomplete defaultName="" placeholder="buscar contato" onSelect={(c) => f.setData('remetente_contact_id', c.id)} onClear={() => f.setData('remetente_contact_id', 0)} />
        </Campo>
        <Campo id="tx-dest" label="Destinatário" erro={f.errors.destinatario_contact_id}>
          <CustomerSearchAutocomplete defaultName="" placeholder="buscar contato" onSelect={(c) => f.setData('destinatario_contact_id', c.id)} onClear={() => f.setData('destinatario_contact_id', 0)} />
        </Campo>
        <Campo id="tx-tom" label="Tomador do serviço" erro={f.errors.tomador}>
          <Select value={f.data.tomador} onValueChange={(v) => f.setData('tomador', v)}>
            <SelectTrigger id="tx-tom"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="remetente">Remetente</SelectItem><SelectItem value="expedidor">Expedidor</SelectItem>
              <SelectItem value="recebedor">Recebedor</SelectItem><SelectItem value="destinatario">Destinatário</SelectItem>
            </SelectContent>
          </Select>
        </Campo>
        {outro && (
          <Campo id="tx-outro" label={outro === 'expedidor_contact_id' ? 'Expedidor' : 'Recebedor'} erro={f.errors[outro]}>
            <CustomerSearchAutocomplete key={outro} defaultName="" placeholder="buscar contato" onSelect={(c) => f.setData(outro, c.id)} onClear={() => f.setData(outro, 0)} />
          </Campo>
        )}
        <Campo id="tx-cfop" label="CFOP" erro={f.errors.cfop}><Input id="tx-cfop" inputMode="numeric" maxLength={4} value={f.data.cfop} onChange={(e) => f.setData('cfop', e.target.value.replace(/\D/g, ''))} /></Campo>
        <Campo id="tx-mi" label="Município de início" erro={f.errors.municipio_inicio}><Input id="tx-mi" value={f.data.municipio_inicio} onChange={(e) => f.setData('municipio_inicio', e.target.value)} /></Campo>
        <Campo id="tx-mf" label="Município de fim" erro={f.errors.municipio_fim}><Input id="tx-mf" value={f.data.municipio_fim} onChange={(e) => f.setData('municipio_fim', e.target.value)} /></Campo>
      </div></section>
      <section className="fx-drawer-sec"><h4>Carga</h4><div className={grade}>
        <Campo id="tx-prod" label="Produto predominante" erro={f.errors.produto_predominante} cheio><Input id="tx-prod" placeholder="Ex.: material gráfico impresso" value={f.data.produto_predominante} onChange={(e) => f.setData('produto_predominante', e.target.value)} /></Campo>
        <Campo id="tx-valor" label="Valor da carga (R$)" erro={f.errors.valor_carga}><Input id="tx-valor" inputMode="decimal" value={f.data.valor_carga} onChange={(e) => f.setData('valor_carga', e.target.value)} /></Campo>
        <Campo id="tx-chave" label="Chave da NF-e transportada" erro={f.errors.chave_nfe_44}><Input id="tx-chave" placeholder="colar a chave de 44 dígitos" value={f.data.chave_nfe_44} onChange={(e) => f.setData('chave_nfe_44', e.target.value)} /></Campo>
        <Campo id="tx-pesoc" label="Peso da carga (kg)" erro={f.errors.peso_kg}><Input id="tx-pesoc" inputMode="decimal" value={f.data.peso_kg} onChange={(e) => f.setData('peso_kg', e.target.value)} /></Campo>
      </div></section>
      <section className="fx-drawer-sec"><h4>Frete</h4><div className={grade}>
        <Campo id="tx-frete" label="Valor do frete (R$)" erro={f.errors.valor_prestacao}><Input id="tx-frete" inputMode="decimal" value={f.data.valor_prestacao} onChange={(e) => f.setData('valor_prestacao', e.target.value)} /></Campo>
        <Campo id="tx-rntrc" label="RNTRC (registro na ANTT)" erro={f.errors.rntrc}><Input id="tx-rntrc" inputMode="numeric" maxLength={8} value={f.data.rntrc} onChange={(e) => f.setData('rntrc', e.target.value.replace(/\D/g, ''))} /></Campo>
        {cadastro && !cadastro.simples && (
          <>
            <Campo id="tx-cst" label="ICMS do frete" erro={f.errors.cst_icms}><Lista id="tx-cst" valor={f.data.cst_icms} opcoes={cadastro.csts} onChange={(v) => f.setData('cst_icms', v)} /></Campo>
            {f.data.cst_icms === '00' && <Campo id="tx-aliq" label="Alíquota do ICMS (%)" erro={f.errors.aliquota_icms}><Input id="tx-aliq" inputMode="decimal" value={f.data.aliquota_icms} onChange={(e) => f.setData('aliquota_icms', e.target.value)} /></Campo>}
          </>
        )}
      </div>{cadastro?.simples && <small className="text-[var(--fx-text-mute)]">Empresa do Simples: o CT-e sai sem destaque de ICMS.</small>}</section>
    </Corpo>
  );
}

function Corpo({ titulo, sub, onClose, acao, children }: { titulo: string; sub: string; onClose: () => void; acao: ReactNode; children: ReactNode }) {
  return (
    <DrawerBase open onClose={onClose} ariaLabel={titulo} width={760}
      header={<div className="fx-drawer-titulo"><h2>{titulo}</h2><p>{sub}</p></div>}
      footer={<>
        <small className="text-[var(--fx-text-mute)]">Fica salvo como rascunho. Nada é enviado à SEFAZ.</small>
        <div className="fx-drawer-f-r"><Button type="button" {...btnProps('ghost')} onClick={onClose}>Cancelar</Button>{acao}</div>
      </>}>
      {children}
    </DrawerBase>
  );
}

export default function TransporteDrawer({ tipo, notas, cadastro, onClose }: { tipo: 'mdfe' | 'cte'; notas: NotaSemMdfe[]; cadastro?: CadastroDoTransporte; onClose: () => void }) {
  return tipo === 'mdfe' ? <FormMdfe notas={notas} cadastro={cadastro} onClose={onClose} /> : <FormCte cadastro={cadastro} onClose={onClose} />;
}
