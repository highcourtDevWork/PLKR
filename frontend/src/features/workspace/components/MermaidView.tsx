import { useEffect, useId, useState } from 'react'
import { useThemeStore } from '@/stores/theme'

type Mermaid = (typeof import('mermaid'))['default']
let mermaidModule: Promise<Mermaid> | null = null
const loadMermaid = () => (mermaidModule ??= import('mermaid').then((m) => m.default))

let renderCount = 0

/**
 * Renders a Mermaid definition as SVG, debounced while typing. Mermaid runs with securityLevel "strict",
 * which disables click handlers and sanitizes labels before the SVG is inserted.
 */
export function MermaidView({ source }: { source: string }) {
  const theme = useThemeStore((s) => s.theme)
  const baseId = useId().replace(/[^a-zA-Z0-9]/g, '')
  const [svg, setSvg] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let cancelled = false
    const timer = window.setTimeout(async () => {
      const text = source.trim()
      if (!text) {
        setSvg(null)
        setError(null)
        return
      }
      const mermaid = await loadMermaid()
      const dark = document.documentElement.classList.contains('dark')
      mermaid.initialize({ startOnLoad: false, securityLevel: 'strict', theme: dark ? 'dark' : 'neutral', fontFamily: 'inherit' })
      try {
        await mermaid.parse(text)
        const { svg: rendered } = await mermaid.render(`mermaid-${baseId}-${++renderCount}`, text)
        if (!cancelled) {
          setSvg(rendered)
          setError(null)
        }
      } catch (e) {
        if (!cancelled) setError(e instanceof Error ? e.message : String(e))
      }
    }, 300)
    return () => {
      cancelled = true
      window.clearTimeout(timer)
    }
  }, [source, theme, baseId])

  return (
    <div className="space-y-2">
      {error && (
        <p role="alert" className="rounded-lg border-[1.5px] border-rose-300 bg-rose-50 px-3 py-2 font-mono text-xs whitespace-pre-wrap text-rose-800 dark:bg-rose-950/40 dark:text-rose-300">
          {error}
        </p>
      )}
      {svg ? (
        // Sanitized by Mermaid (securityLevel "strict").
        <div className={`overflow-auto [&_svg]:mx-auto [&_svg]:h-auto [&_svg]:max-w-full ${error ? 'opacity-40' : ''}`} data-testid="diagram-preview" dangerouslySetInnerHTML={{ __html: svg }} />
      ) : (
        !error && <p className="py-10 text-center text-sm text-slate-400">The diagram appears here as you type.</p>
      )}
    </div>
  )
}
