import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Alert } from '@/components/ui/states'
import { toApiError } from '@/lib/errors'
import { useSetWordStatus } from '../hooks/useEnglish'
import { DOMAIN_LABELS, type VocabularyWord } from '../types'

const canSpeak = () => typeof window !== 'undefined' && 'speechSynthesis' in window

/** Reads text aloud with the browser's own voice. */
function speak(text: string) {
  const utterance = new SpeechSynthesisUtterance(text)
  utterance.lang = 'en-GB'
  utterance.rate = 0.9
  window.speechSynthesis.cancel()
  window.speechSynthesis.speak(utterance)
}

export function WordCard({ word }: { word: VocabularyWord }) {
  const setStatus = useSetWordStatus()
  const pending = setStatus.isPending ? setStatus.variables.status : null

  return (
    <li className="flex flex-col gap-2 rounded-xl border-[1.5px] border-slate-300 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="text-lg font-bold">{word.word}</h3>
        {canSpeak() && (
          <Button variant="ghost" onClick={() => speak(`${word.word}. ${word.example}`)} aria-label={`Listen to ${word.word}`} title="Listen">
            🔊
          </Button>
        )}
        <span className="ml-auto flex gap-1.5">
          <Badge>{DOMAIN_LABELS[word.domain]}</Badge>
          <Badge tone="indigo">{word.cefr_level}</Badge>
        </span>
      </div>
      <p className="text-xs text-slate-500 dark:text-slate-400">
        {word.part_of_speech} · {word.ipa}
      </p>
      <p className="text-sm">{word.definition}</p>
      <p className="text-sm text-slate-600 italic dark:text-slate-300">“{word.example}”</p>
      {setStatus.isError && <Alert>{toApiError(setStatus.error).message}</Alert>}
      <div className="mt-auto flex flex-wrap items-center gap-2 pt-2">
        {word.status === 'learning' ? (
          <Badge tone="amber">In your revision</Badge>
        ) : (
          <Button loading={pending === 'learning'} disabled={setStatus.isPending} onClick={() => setStatus.mutate({ id: word.id, status: 'learning' })} aria-label={`Learn ${word.word}`}>
            + Learn
          </Button>
        )}
        {word.status === 'known' ? (
          <Badge tone="emerald">Known</Badge>
        ) : (
          <Button variant="secondary" loading={pending === 'known'} disabled={setStatus.isPending} onClick={() => setStatus.mutate({ id: word.id, status: 'known' })} aria-label={`I know ${word.word}`}>
            I know it
          </Button>
        )}
      </div>
    </li>
  )
}
