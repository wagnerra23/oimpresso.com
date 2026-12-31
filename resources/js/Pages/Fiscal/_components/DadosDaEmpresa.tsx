// Os dados da empresa que saem na nota (CadastroDoEmitente). Só aparece com a função ligada na empresa.
import { useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { maskCEP, maskCNPJ } from '@/Lib/br-mask';

export interface Emitente {
  cnpj: string;
  razao_social: string;
  ie: string;
  rua: string;
  numero: string;
  bairro: string;
  cep: string;
  cidade: string;
  uf: string;
  soLeitura: boolean;
  completo: boolean;
  cnpjRepetido: boolean;
}

type Campo = 'cnpj' | 'razao_social' | 'ie' | 'rua' | 'numero' | 'bairro' | 'cep';

const CAMPOS: { nome: Campo; rotulo: string; max: number; largo?: boolean }[] = [
  { nome: 'cnpj', rotulo: 'CNPJ', max: 18 },
  { nome: 'ie', rotulo: 'Inscrição estadual', max: 20 },
  { nome: 'razao_social', rotulo: 'Razão social', max: 60, largo: true },
  { nome: 'cep', rotulo: 'CEP', max: 9 },
  { nome: 'bairro', rotulo: 'Bairro', max: 30 },
  { nome: 'rua', rotulo: 'Rua', max: 60 },
  { nome: 'numero', rotulo: 'Número', max: 10 },
];
const mascara = (nome: Campo, v: string) => (nome === 'cnpj' ? maskCNPJ(v) : nome === 'cep' ? maskCEP(v) : v);

export default function DadosDaEmpresa({ emitente }: { emitente: Emitente }) {
  const form = useForm<Record<Campo, string>>({
    cnpj: maskCNPJ(emitente.cnpj), ie: emitente.ie, razao_social: emitente.razao_social, cep: maskCEP(emitente.cep),
    bairro: emitente.bairro, rua: emitente.rua, numero: emitente.numero,
  });
  // A cidade buscada agora; sem busca, a que está gravada (que chega nova do servidor depois de salvar).
  const [achada, setAchada] = useState('');
  const cidade = achada || (emitente.cidade ? `${emitente.cidade} / ${emitente.uf}` : '');
  const [buscando, setBuscando] = useState(false);

  const buscar = async (por: 'cnpj' | 'cep') => {
    setBuscando(true);
    try {
      const r = await fetch(`/fiscal/config/emitente/consulta?${por}=${encodeURIComponent(form.data[por])}`, { headers: { Accept: 'application/json' } });
      const achado = await r.json().catch(() => ({}));
      if (!r.ok) return void toast.error(achado.mensagem ?? 'Não foi possível buscar. Preencha à mão.');
      const novos = Object.fromEntries(CAMPOS.filter((c) => achado[c.nome]).map((c) => [c.nome, mascara(c.nome, achado[c.nome])]));
      form.setData({ ...form.data, ...novos });
      if (achado.cidade) setAchada(`${achado.cidade} / ${achado.uf}`);
    } catch {
      toast.error('Sem resposta. Confira a internet e tente de novo.');
    } finally {
      setBuscando(false);
    }
  };
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/fiscal/config/emitente', {
      preserveScroll: true,
      onSuccess: () => toast.success('Dados da empresa salvos.'),
      onError: () => toast.error('Confira os campos marcados.'),
    });
  };

  return (
    <section id="dados-da-empresa" className="fx-cert-card" style={{ marginBottom: 14, scrollMarginTop: 80 }} data-contract="fiscal-config-emitente">
      <h3>
        <Building2 size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
        Dados da empresa na nota
      </h3>
      <p className="lead">
        {emitente.soLeitura
          ? 'Estes dados vêm do programa instalado. Para mudar, altere lá.'
          : emitente.completo
            ? 'É assim que a empresa aparece em cada NF-e e NFC-e.'
            : 'Sem estes dados a empresa não emite NF-e nem NFC-e. Digite o CNPJ e busque o resto.'}
      </p>
      {emitente.cnpjRepetido && (
        <p className="lead" role="status">Este CNPJ também está em outra empresa do sistema. Confira o número antes de emitir.</p>
      )}
      <Stack asChild gap={3} className="max-w-xl"><form onSubmit={salvar} noValidate>
        <Grid min="sm" gap={3}>
          {CAMPOS.map(({ nome, rotulo, max, largo }) => (
            <div key={nome} className={largo ? 'col-span-full' : undefined}>
              <Label htmlFor={`emitente-${nome}`} className="text-xs">{rotulo}</Label>
              <Inline gap={2}>
                <Input id={`emitente-${nome}`} value={form.data[nome]} maxLength={max} readOnly={emitente.soLeitura}
                  aria-invalid={!!form.errors[nome]} aria-describedby={form.errors[nome] ? `emitente-${nome}-erro` : undefined}
                  onChange={(e) => form.setData(nome, mascara(nome, e.target.value))} />
                {(nome === 'cnpj' || nome === 'cep') && !emitente.soLeitura && (
                  <Button type="button" variant="outline" disabled={buscando || !form.data[nome]} onClick={() => buscar(nome)}
                    aria-label={nome === 'cnpj' ? 'Buscar pelo CNPJ' : 'Buscar pelo CEP'}>Buscar</Button>
                )}
              </Inline>
              {form.errors[nome] && <small id={`emitente-${nome}-erro`} role="alert" className="text-destructive">{form.errors[nome]}</small>}
            </div>
          ))}
        </Grid>
        <small>Cidade: {cidade || 'sai do CEP'}</small>
        {!emitente.soLeitura && (
          <div><Button type="submit" variant="cowork-primary" disabled={form.processing || !form.isDirty}>Salvar dados da empresa</Button></div>
        )}
      </form></Stack>
    </section>
  );
}
