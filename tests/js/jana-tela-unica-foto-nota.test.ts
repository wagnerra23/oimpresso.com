// UC-JUNICA-65: "Mandar foto de nota" no "+" do campo. A foto vai ao servidor, a linha volta para a pessoa e a conta
// a pagar abre ao lado como a tela de verdade (naTela). Nada é gravado aqui.
import { describe, expect, it, vi } from 'vitest';
import { lerNota, LINHAS_DA_NOTA } from '@/Pages/Jana/_components/unica/fotoDeNota';

const foto = (tipo = 'image/jpeg', tamanho = 1000) => new File([new Uint8Array(tamanho)], 'nota.jpg', { type: tipo });
const resposta = (status: number, corpo: unknown) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });

describe('UC-JUNICA-65 · foto de nota', () => {
  it('manda a foto e abre a conta a pagar ao lado com a linha da Jana', async () => {
    const abrir = { tipo: 'conta_pagar_da_nota', id: 7, rotulo: 'Conta a pagar nova', valor: null, destaque: null };
    const enviar = vi.fn(async () => resposta(201, { resposta: 'Li a nota de Lonas do Sul Fictícia. Nada foi gravado.', abrir }));

    const r = await lerNota(foto(), enviar as unknown as typeof fetch);

    expect(enviar).toHaveBeenCalledTimes(1);
    const [url, init] = enviar.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe('/ia/unica/nota');
    expect((init.body as FormData).get('foto')).toBeInstanceOf(File);
    expect(r).toEqual({ linha: 'Li a nota de Lonas do Sul Fictícia. Nada foi gravado.', abrir: { ...abrir, naTela: true } });
  });

  it('o erro do servidor vira a linha e nada abre', async () => {
    const enviar = vi.fn(async () => resposta(422, { erro: 'Não consegui ler o fornecedor e o valor total dessa nota. Tire outra foto, de frente e com luz.' }));
    expect(await lerNota(foto(), enviar as unknown as typeof fetch)).toEqual({ linha: expect.stringContaining('Tire outra foto'), abrir: null });

    const caiu = vi.fn(async () => { throw new TypeError('rede'); });
    expect(await lerNota(foto(), caiu as unknown as typeof fetch)).toEqual({ linha: LINHAS_DA_NOTA.falhou, abrir: null });
  });

  it('PDF ou foto acima de 5 MB nem vão ao servidor', async () => {
    const enviar = vi.fn();
    expect((await lerNota(foto('application/pdf'), enviar as unknown as typeof fetch)).abrir).toBeNull();
    expect(await lerNota(foto('image/png', 5 * 1024 * 1024 + 1), enviar as unknown as typeof fetch)).toEqual({ linha: LINHAS_DA_NOTA.grande, abrir: null });
    expect(enviar).not.toHaveBeenCalled();
  });
});
