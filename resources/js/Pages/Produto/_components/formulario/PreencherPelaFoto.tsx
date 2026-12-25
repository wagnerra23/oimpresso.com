// UC-VLOJ-457: "Preencher pela foto" no cadastro de peça nova. Só existe com a chave `peca_pela_foto` da empresa. Usa a foto já
// escolhida no formulário; preço, grade e fiscal continuam da pessoa, e nada é gravado antes do Salvar.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Stack } from '@/Components/layout';
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { enviarJson } from '@/Lib/enviarJson';
import { reduzirFoto } from '@/Lib/reduzirFoto';
import type { CamposProduto, DefinirCampo } from './tipos';

interface Sugestao { nome: string; category_id: number | null; categoria: string | null; cores: string[]; descricao: string }

export function PreencherPelaFoto({ data, definir }: { data: CamposProduto; definir: DefinirCampo }) {
  const { parada, franquia } = useLimiteDaIa();
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState('');
  const foto = data.image instanceof File ? data.image : null;

  const preencher = async () => {
    if (!foto) return;
    const corpo = new FormData();
    setOcupado(true);
    corpo.append('foto', await reduzirFoto(foto));
    const r = await enviarJson<Sugestao>('/loja/ia/peca', corpo);
    setOcupado(false);
    if (!r.ok) { setAviso(Object.values(r.erros)[0] ?? ''); return; }
    // O que a pessoa já escreveu fica; a IA só completa o que está vazio.
    const s = r.dados;
    if (!data.name.trim()) definir('name', s.nome);
    if (!data.category_id && s.category_id) definir('category_id', s.category_id);
    if (!(data.product_description ?? '').trim()) definir('product_description', s.descricao);
    setAviso(`Sugestão da IA: ${s.nome}${s.categoria ? `, em ${s.categoria}` : ', sem categoria parecida na sua lista'}${s.cores.length ? `. Cores que ela viu: ${s.cores.join(', ')}` : ''}. Confira antes de salvar.`);
  };

  return (
    <Stack gap={1} align="start">
      <Button type="button" variant="outline" size="sm" disabled={!foto || ocupado || parada} onClick={() => void preencher()}>{ocupado ? 'Olhando a foto…' : 'Preencher pela foto'}</Button>
      <p role="status" className="text-[12px] text-muted-foreground">
        {aviso || (parada ? (franquia === null ? 'A empresa ainda não tem limite de IA definido.' : 'A empresa chegou no limite de IA deste mês.') : foto ? 'A IA sugere nome, categoria e descrição.' : 'Escolha a imagem do produto para a IA sugerir nome, categoria e descrição.')}
      </p>
    </Stack>
  );
}
