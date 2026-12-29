// Campo de data do filtro da lista de compras (UC-PURIDX-10). Digitando o ano, o navegador emite datas
// parciais (0002-…, 0202-…) a cada tecla: o campo mostra o parcial, e só a data completa consulta.
import { useEffect, useState } from 'react';
import { Input } from '@/Components/ui/input';
import { dataCompleta } from '@/Pages/Relatorios/_shared/periodo';

export default function DataDoFiltro({ rotulo, valor, onMudar }: {
  rotulo: string;
  valor: string;
  onMudar: (valor: string) => void;
}) {
  const [rascunho, setRascunho] = useState(valor);
  useEffect(() => setRascunho(valor), [valor]);
  return (
    <Input
      type="date"
      value={rascunho}
      onChange={(e) => {
        const v = e.target.value;
        setRascunho(v);
        if (v === '' || dataCompleta(v)) onMudar(v);
      }}
      className="h-8 text-[12.5px]"
      style={{ width: 140 }}
      aria-label={rotulo}
      title={rotulo}
    />
  );
}
