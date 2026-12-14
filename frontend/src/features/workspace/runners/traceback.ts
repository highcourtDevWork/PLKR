/** Keeps the traceback header and the frames of the user's code, dropping Pyodide's own frames. */
export function cleanTraceback(text: string): string {
  const lines = text.replace(/\n$/, '').split('\n')
  const first = lines.findIndex((l) => l.includes('File "<exec>"'))
  if (first === -1) return lines.join('\n')
  const header = lines[0].startsWith('Traceback') ? [lines[0]] : []
  return [...header, ...lines.slice(first)].join('\n').replaceAll('File "<exec>", line', 'Line')
}
