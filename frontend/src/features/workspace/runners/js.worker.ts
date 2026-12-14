/// <reference lib="webworker" />
// Runs a JavaScript snippet in its own worker: console output is sent back to the page, and the page
// terminates the worker after the time limit. The worker has no access to the page, its DOM or cookies.
import type { WorkerMessage } from './messages'

const post = (message: WorkerMessage) => self.postMessage(message)

function show(value: unknown): string {
  if (typeof value === 'string') return value
  if (value instanceof Error) return value.stack ?? `${value.name}: ${value.message}`
  if (typeof value === 'function' || typeof value === 'symbol' || value === undefined) return String(value)
  if (typeof value === 'bigint') return `${value}n`
  try {
    const json = JSON.stringify(value, (_key, v: unknown) => {
      if (v instanceof Map) return Object.fromEntries(v)
      if (v instanceof Set) return [...v]
      if (typeof v === 'bigint') return `${v}n`
      if (v === undefined) return null
      return v
    })
    if (json === undefined) return String(value)
    return json.length > 80 ? JSON.stringify(JSON.parse(json), null, 2) : json
  } catch {
    return String(value) // circular structures
  }
}

const write = (stream: 'stdout' | 'stderr') => (...args: unknown[]) => post({ type: stream, text: args.map(show).join(' ') })
console.log = console.info = console.debug = write('stdout')
console.warn = console.error = write('stderr')

self.onmessage = async (event: MessageEvent<{ code: string }>) => {
  post({ type: 'ready' })
  try {
    // An async wrapper allows top-level await in the snippet.
    await new Function(`return (async () => {\n${event.data.code}\n})()`)()
    post({ type: 'done' })
  } catch (error) {
    post({ type: 'error', text: show(error) })
  }
}
