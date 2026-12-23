// O que as duas telas de conexão do Claude usam: ConectarClaude (o dono) e ConexoesIa (a plataforma).

export function haQuanto(iso: string): string {
  const minutos = Math.round((Date.now() - new Date(iso).getTime()) / 60_000)
  if (minutos < 2) return 'agora há pouco'
  if (minutos < 60) return `há ${minutos} minutos`
  const horas = Math.round(minutos / 60)
  if (horas < 24) return horas === 1 ? 'há 1 hora' : `há ${horas} horas`
  const dias = Math.round(horas / 24)
  return dias === 1 ? 'há 1 dia' : `há ${dias} dias`
}

export function pedir(metodo: 'POST' | 'DELETE', url: string, corpo?: Record<string, string>): Promise<Response> {
  return fetch(url, {
    method: metodo,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: corpo ? JSON.stringify(corpo) : undefined,
  })
}

/** A mensagem do servidor quando existe; senão, uma que diz o que fazer. */
export async function motivo(res: Response): Promise<string> {
  const dados = (await res.json().catch(() => null)) as { message?: string } | null
  return res.status === 422 && dados?.message ? dados.message : 'Não deu certo. Atualize a página e tente de novo.'
}
