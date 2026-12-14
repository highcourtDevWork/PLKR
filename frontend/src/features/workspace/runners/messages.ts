/** Messages a runner worker sends back to the page. */
export type WorkerMessage =
  | { type: 'ready' } // the runtime is loaded; the time limit starts now
  | { type: 'stdout' | 'stderr'; text: string }
  | { type: 'error'; text: string } // an uncaught error or exception, with its stack or traceback
  | { type: 'done' }
