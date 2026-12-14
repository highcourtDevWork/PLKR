import type { WorkerMessage } from './messages'

export type RunnableLanguage = 'javascript' | 'python'
export interface OutputLine {
  stream: 'stdout' | 'stderr'
  text: string
}
export interface RunResult {
  status: 'ok' | 'error' | 'timeout' | 'stopped'
  /** Time spent running the code (after the runtime loaded). */
  ms: number
}
interface RunOptions {
  onOutput: (line: OutputLine) => void
  /** 'loading' while the runtime downloads (Python's first run), then 'running'. */
  onPhase?: (phase: 'loading' | 'running') => void
  signal?: AbortSignal
}

export const TIME_LIMIT_MS: Record<RunnableLanguage, number> = { javascript: 5000, python: 10000 }
const LOAD_LIMIT_MS = 120000 // first Python run downloads the runtime
const MAX_LINES = 2000

// One warm Python worker is kept between runs (loading Pyodide takes seconds); JavaScript gets a fresh one each time.
let pythonWorker: Worker | null = null

function createWorker(language: RunnableLanguage): Worker {
  return language === 'javascript'
    ? new Worker(new URL('./js.worker.ts', import.meta.url), { type: 'module' })
    : new Worker(new URL('./python.worker.ts', import.meta.url), { type: 'module' })
}

/** Runs code off the main thread, streaming its output. Runaway code is stopped by terminating the worker. */
export function runCode(language: RunnableLanguage, code: string, { onOutput, onPhase, signal }: RunOptions): Promise<RunResult> {
  const reuse = language === 'python'
  const worker = reuse ? (pythonWorker ??= createWorker('python')) : createWorker(language)
  const started = performance.now()
  let runStart = started
  let lines = 0

  return new Promise((resolve) => {
    let timer = window.setTimeout(() => finish('timeout'), reuse ? LOAD_LIMIT_MS : TIME_LIMIT_MS[language])

    const finish = (status: RunResult['status']) => {
      window.clearTimeout(timer)
      worker.onmessage = null
      worker.onerror = null
      signal?.removeEventListener('abort', abort)
      // A stopped, timed-out or failed-to-load worker is discarded; a finished Python worker stays warm.
      if (!reuse || status === 'timeout' || status === 'stopped') {
        worker.terminate()
        if (reuse) pythonWorker = null
      }
      resolve({ status, ms: Math.round(performance.now() - runStart) })
    }
    const abort = () => finish('stopped')
    signal?.addEventListener('abort', abort)

    onPhase?.(reuse ? 'loading' : 'running')
    worker.onmessage = (event: MessageEvent<WorkerMessage>) => {
      const message = event.data
      if (message.type === 'ready') {
        runStart = performance.now()
        onPhase?.('running')
        window.clearTimeout(timer)
        timer = window.setTimeout(() => finish('timeout'), TIME_LIMIT_MS[language])
      } else if (message.type === 'stdout' || message.type === 'stderr') {
        if (++lines <= MAX_LINES) onOutput({ stream: message.type, text: message.text })
        else if (lines === MAX_LINES + 1) onOutput({ stream: 'stderr', text: `… output truncated after ${MAX_LINES} lines` })
      } else if (message.type === 'error') {
        onOutput({ stream: 'stderr', text: message.text })
        finish('error')
      } else {
        finish('ok')
      }
    }
    worker.onerror = (event) => {
      event.preventDefault()
      onOutput({ stream: 'stderr', text: event.message || 'The runner failed to start.' })
      if (reuse) pythonWorker = null
      worker.terminate()
      finish('error')
    }

    worker.postMessage({ code, indexURL: new URL(`${import.meta.env.BASE_URL}pyodide/`, window.location.origin).href })
  })
}
