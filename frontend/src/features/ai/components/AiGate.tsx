import type { ComponentProps } from 'react'
import { Button } from '@/components/ui/Button'
import { useAiStatus } from '../hooks/useAi'

export const AI_SETUP_HINT = 'Set LEARNOS_AI_PROVIDER and its key (GEMINI_API_KEY, OPENAI_API_KEY, or ANTHROPIC_API_KEY, or ollama for a local model) in backend/.env to enable AI.'

/** A button for an AI action: disabled while AI isn't configured on the server (or while that is being checked). */
export function AiButton({ disabled, title, ...props }: ComponentProps<typeof Button>) {
  const { configured, checking } = useAiStatus()
  return <Button {...props} disabled={disabled || !configured} title={!configured && !checking ? `AI is off. ${AI_SETUP_HINT}` : title} />
}

/** One quiet line explaining why the AI buttons next to it are disabled. Renders nothing when AI is on. */
export function AiOffHint({ className = '' }: { className?: string }) {
  const { configured, checking } = useAiStatus()
  if (configured || checking) return null
  return (
    <p className={`text-xs text-slate-500 dark:text-slate-400 ${className}`}>
      <span aria-hidden="true">✦ </span>AI is off. {AI_SETUP_HINT}
    </p>
  )
}
