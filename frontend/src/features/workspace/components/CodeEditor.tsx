import { cpp } from '@codemirror/lang-cpp'
import { html } from '@codemirror/lang-html'
import { java } from '@codemirror/lang-java'
import { javascript } from '@codemirror/lang-javascript'
import { php } from '@codemirror/lang-php'
import { python } from '@codemirror/lang-python'
import { sql } from '@codemirror/lang-sql'
import { Prec, type Extension } from '@codemirror/state'
import { EditorView, keymap } from '@codemirror/view'
import CodeMirror from '@uiw/react-codemirror'
import { useMemo } from 'react'
import { useThemeStore } from '@/stores/theme'
import type { CodeLanguage } from '../types'

const languageExtension: Record<CodeLanguage, () => Extension> = {
  php: () => php(),
  javascript: () => javascript(),
  typescript: () => javascript({ typescript: true }),
  python: () => python(),
  html: () => html(),
  sql: () => sql(),
  java: () => java(),
  cpp: () => cpp(),
}

interface CodeEditorProps {
  value: string
  language: CodeLanguage
  onChange: (value: string) => void
  /** Ctrl/Cmd+Enter */
  onRun?: () => void
  /** Ctrl/Cmd+S */
  onSave?: () => void
}

/** CodeMirror with syntax highlighting, line numbers, bracket matching and auto-indent for the chosen language. */
export default function CodeEditor({ value, language, onChange, onRun, onSave }: CodeEditorProps) {
  const theme = useThemeStore((s) => s.theme)
  const dark = theme === 'dark' || (theme === 'system' && document.documentElement.classList.contains('dark'))

  const extensions = useMemo(
    (): Extension[] => [
      languageExtension[language](),
      EditorView.lineWrapping,
      EditorView.contentAttributes.of({ 'aria-label': 'Code editor' }),
      Prec.highest(
        keymap.of([
          { key: 'Mod-Enter', run: () => (onRun?.(), true) },
          { key: 'Mod-s', preventDefault: true, run: () => (onSave?.(), true) },
        ]),
      ),
    ],
    [language, onRun, onSave],
  )

  return (
    <CodeMirror
      value={value}
      onChange={onChange}
      extensions={extensions}
      theme={dark ? 'dark' : 'light'}
      height="100%"
      basicSetup={{ tabSize: language === 'python' || language === 'php' ? 4 : 2 }}
      className="h-full text-[13px] [&_.cm-editor]:h-full [&_.cm-editor.cm-focused]:outline-none [&_.cm-scroller]:font-mono"
    />
  )
}
