/**
 * Fiscal › Configuração › Lojas que emitem com o próprio CNPJ (UC-FCFG-39). Antes, só por comando no servidor.
 * Aparece para quem tem mais de uma loja. Loja nova nasce em teste; ir para produção pede a confirmação escrita.
 */
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { maskCEP } from '@/Lib/br-mask';

import { oQueFalta, type Loja, type LojasEmissoras } from '../_lib/loja-emissora';

const erroCss = { color: 'var(--bad)', display: 'block', fontSize: 12 } as const;
const REGIMES: Array<[string, string]> = [['0', 'O mesmo da empresa'], ['1', 'Simples Nacional'], ['2', 'Simples, acima do sublimite'], ['3', 'Regime normal'], ['4', 'MEI']];

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <div>
      <label htmlFor={id} style={{ display: 'block', fontSize: 12, marginBottom: 4 }}>{rotulo}</label>
      {children}
      {erro && <small role="alert" style={erroCss}>{erro}</small>}
    </div>
  );
}

function EditarLoja({ loja, serieSugerida, fechar }: { loja: Loja; serieSugerida: string; fechar: () => void }) {
  const e = loja.emissora;
  const f = useForm({
    serie_nfe: e?.serie_nfe ?? serieSugerida, serie_nfce: e?.serie_nfce ?? '', crt: e?.crt ? String(e.crt) : '0', ambiente: e?.ambiente ?? 2,
    logradouro: loja.endereco.logradouro, numero: loja.endereco.numero, bairro: loja.endereco.bairro, cep: maskCEP(loja.endereco.cep), confirmacao: '', motivo: '',
  });
  const erros = f.errors as Record<string, string | undefined>;
  const troca = f.data.ambiente !== (e?.ambiente ?? 2);
  const destino = f.data.ambiente === 1 ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO';
  const texto = (nome: 'serie_nfe' | 'serie_nfce' | 'logradouro' | 'numero' | 'bairro' | 'cep' | 'confirmacao', rotulo: string, max: number) => (
    <Campo id={`loja-${nome}`} rotulo={rotulo} erro={erros[nome]}>
      <Input id={`loja-${nome}`} value={f.data[nome]} maxLength={max} onChange={(x) => f.setData(nome, nome === 'cep' ? maskCEP(x.target.value) : x.target.value)} />
    </Campo>
  );
  const enviar = (x: FormEvent) => {
    x.preventDefault();
    // "O mesmo da empresa" vai vazio.
    f.transform((d) => ({ ...d, crt: d.crt === '0' ? null : d.crt }));
    f.post(`/nfe-brasil/configuracao/lojas/${loja.id}`, { preserveScroll: true, onSuccess: fechar });
  };

  return (
    <form onSubmit={enviar} aria-label={`Cadastro fiscal da loja ${loja.nome}`} style={{ marginTop: 10, display: 'grid', gap: 10 }}>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10 }}>
        {texto('serie_nfe', 'Série da NF-e', 3)}
        {texto('serie_nfce', 'Série da NFC-e (se usar)', 3)}
        <Campo id="loja-crt" rotulo="Regime da loja" erro={erros.crt}>
          <Select value={f.data.crt} onValueChange={(v) => f.setData('crt', v)}>
            <SelectTrigger id="loja-crt"><SelectValue /></SelectTrigger>
            <SelectContent>{REGIMES.map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}</SelectContent>
          </Select>
        </Campo>
        {texto('cep', 'CEP', 9)}
        {texto('logradouro', 'Rua', 60)}
        {texto('numero', 'Número', 10)}
        {texto('bairro', 'Bairro', 60)}
      </div>
      <small style={{ opacity: 0.75 }}>A série separa a numeração desta loja. Use uma que nenhuma outra loja use.</small>
      <div>
        <span id="loja-ambiente-rotulo" style={{ display: 'block', fontSize: 12, marginBottom: 4 }}>As notas desta loja saem</span>
        <RadioGroup aria-labelledby="loja-ambiente-rotulo" value={String(f.data.ambiente)} onValueChange={(v) => f.setData('ambiente', Number(v))} style={{ display: 'flex', flexWrap: 'wrap', gap: 16 }}>
          {([[2, 'em teste, sem valor fiscal'], [1, 'valendo']] as const).map(([v, r]) => (
            <label key={v} htmlFor={`loja-ambiente-${v}`} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, minHeight: 32, fontSize: 13 }}>
              <RadioGroupItem id={`loja-ambiente-${v}`} value={String(v)} /> {r}
            </label>
          ))}
        </RadioGroup>
      </div>
      {erros.ambiente && <small role="alert" style={erroCss}>{erros.ambiente}</small>}
      {troca && (
        <div style={{ display: 'grid', gap: 10 }}>
          {texto('confirmacao', `Digite ${destino} para confirmar`, 40)}
          <Campo id="loja-motivo" rotulo="Motivo da troca" erro={erros.motivo}>
            <Textarea id="loja-motivo" rows={2} maxLength={255} value={f.data.motivo} onChange={(x) => f.setData('motivo', x.target.value)} />
          </Campo>
        </div>
      )}
      {erros.loja && <small role="alert" style={erroCss}>{erros.loja}</small>}
      <div style={{ display: 'flex', gap: 8 }}>
        <Button type="submit" size="sm" disabled={f.processing}>{f.processing ? 'Salvando…' : e ? 'Salvar loja' : 'Emitir com o CNPJ desta loja'}</Button>
        <Button type="button" size="sm" variant="ghost" onClick={fechar}>Voltar</Button>
      </div>
    </form>
  );
}

function CertificadoDaLoja({ loja, fechar }: { loja: Loja; fechar: () => void }) {
  const f = useForm<{ certificado: File | null; senha: string }>({ certificado: null, senha: '' });
  const enviar = (x: FormEvent) => {
    x.preventDefault();
    f.post(`/nfe-brasil/configuracao/lojas/${loja.id}/certificado`, { forceFormData: true, preserveScroll: true, onSuccess: fechar, onFinish: () => f.reset('senha') });
  };
  return (
    <form onSubmit={enviar} aria-label={`Certificado da loja ${loja.nome}`} style={{ marginTop: 10, display: 'grid', gap: 10, maxWidth: 420 }}>
      <Campo id="loja-pfx" rotulo="Arquivo do certificado A1 (.pfx ou .p12)" erro={f.errors.certificado}>
        <Input id="loja-pfx" type="file" accept=".pfx,.p12" onChange={(x) => f.setData('certificado', x.target.files?.[0] ?? null)} />
      </Campo>
      <Campo id="loja-senha" rotulo="Senha do certificado" erro={f.errors.senha}>
        <Input id="loja-senha" type="password" autoComplete="off" maxLength={80} value={f.data.senha} onChange={(x) => f.setData('senha', x.target.value)} />
      </Campo>
      <div style={{ display: 'flex', gap: 8 }}>
        <Button type="submit" size="sm" disabled={f.processing || !f.data.certificado || !f.data.senha}>{f.processing ? 'Enviando…' : 'Enviar certificado'}</Button>
        <Button type="button" size="sm" variant="ghost" onClick={fechar}>Voltar</Button>
      </div>
    </form>
  );
}

export default function LojasQueEmitem({ dados, podeMudar }: { dados: LojasEmissoras; podeMudar: boolean }) {
  const [aberta, setAberta] = useState<{ id: number; parte: 'dados' | 'certificado' } | null>(null);
  if (dados.lojas.length < 2 && !dados.lojas.some((l) => l.emissora)) return null;

  return (
    <section id="lojas" className="fx-cert-card" style={{ marginBottom: 14, scrollMarginTop: 80 }} data-contract="fiscal-config-lojas">
      <h3>Lojas que emitem com o próprio CNPJ</h3>
      <p className="lead">Loja cadastrada aqui sai na nota com o CNPJ, o endereço e a numeração dela. As outras saem com os dados da empresa.</p>
      <ul style={{ display: 'grid', gap: 10, marginTop: 12 }}>
        {dados.lojas.map((l) => {
          const falta = oQueFalta(l);
          const abertaAqui = aberta?.id === l.id ? aberta.parte : null;
          return (
            <li key={l.id} style={{ border: '1px solid var(--border)', borderRadius: 8, padding: 12 }}>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'baseline', justifyContent: 'space-between' }}>
                <b>{l.nome}</b>
                <small style={{ color: falta ? 'var(--bad)' : l.emissora ? 'var(--ok)' : undefined }}>
                  {falta && l.emissora ? 'Incompleta' : l.emissora ? (l.emissora.ambiente === 1 ? 'Emite, valendo' : 'Emite em teste') : 'Sai com os dados da empresa'}
                </small>
              </div>
              <small style={{ display: 'block', opacity: 0.75 }}>
                {[l.cnpj ?? 'sem CNPJ', l.cidade, l.emissora?.serie_nfe && `série ${l.emissora.serie_nfe}`, l.certificado && `certificado até ${l.certificado.validoAte}`].filter(Boolean).join(' · ')}
              </small>
              {falta && <p style={{ fontSize: 13, marginTop: 6 }}>{falta}</p>}
              {!abertaAqui && podeMudar && (
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginTop: 8 }}>
                  {l.faltaNoCadastro.length > 0
                    ? <Button asChild size="sm" variant="outline"><a href="/business-location">Completar o cadastro da loja</a></Button>
                    : <Button type="button" size="sm" variant="outline" onClick={() => setAberta({ id: l.id, parte: 'dados' })}>{l.emissora ? 'Mudar os dados' : 'Emitir com o CNPJ desta loja'}</Button>}
                  {l.emissora && l.outroTitular && <Button type="button" size="sm" variant="outline" onClick={() => setAberta({ id: l.id, parte: 'certificado' })}>{l.certificado ? 'Trocar o certificado' : 'Enviar o certificado'}</Button>}
                </div>
              )}
              {abertaAqui === 'dados' && <EditarLoja loja={l} serieSugerida={dados.serieSugerida} fechar={() => setAberta(null)} />}
              {abertaAqui === 'certificado' && <CertificadoDaLoja loja={l} fechar={() => setAberta(null)} />}
            </li>
          );
        })}
      </ul>
      {!podeMudar && <small style={{ display: 'block', marginTop: 8 }}>Só quem pode trocar o certificado e o ambiente muda isto. Peça a quem administra os papéis.</small>}
    </section>
  );
}
