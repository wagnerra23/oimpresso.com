import { useState } from 'react';
import { alternarCampo, loadSearchFields, saveSearchFields } from '@/Lib/campos-da-busca';

/** Campos da busca de produto escolhidos neste navegador, e como marcar ou desmarcar um deles. */
export function useCamposDaBusca(): [string[], (key: string) => void] {
  const [searchFields, setSearchFields] = useState<string[]>(loadSearchFields);
  const toggleSearchField = (key: string) => {
    const next = alternarCampo(searchFields, key);
    saveSearchFields(next);
    setSearchFields(next);
  };
  return [searchFields, toggleSearchField];
}
