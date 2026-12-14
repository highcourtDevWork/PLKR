/// <reference lib="webworker" />
// Runs Python with Pyodide (CPython compiled to WebAssembly). The runtime is loaded once per worker from this
// app's /pyodide/ files and reused between runs; each run gets fresh globals. The page terminates the worker
// when a run exceeds its time limit.
import { loadPyodide, type PyodideInterface } from 'pyodide'
import type { WorkerMessage } from './messages'
import { cleanTraceback } from './traceback'

const post = (message: WorkerMessage) => self.postMessage(message)
let runtime: Promise<PyodideInterface> | null = null

// Batched handlers get one line per call; drop its trailing newline.
const line = (stream: 'stdout' | 'stderr') => (text: string) => post({ type: stream, text: text.replace(/\n$/, '') })

self.onmessage = async (event: MessageEvent<{ code: string; indexURL: string }>) => {
  try {
    runtime ??= loadPyodide({ indexURL: event.data.indexURL })
    const pyodide = await runtime
    pyodide.setStdout({ batched: line('stdout') })
    pyodide.setStderr({ batched: line('stderr') })
    post({ type: 'ready' })

    const globals = pyodide.globals.get('dict')()
    try {
      await pyodide.runPythonAsync(event.data.code, { globals })
    } finally {
      globals.destroy()
    }
    post({ type: 'done' })
  } catch (error) {
    post({ type: 'error', text: cleanTraceback(error instanceof Error ? error.message : String(error)) })
    // A runtime that failed to load is not reused, so the next run tries again.
    if (runtime && !(await runtime.then(() => true, () => false))) runtime = null
  }
}
