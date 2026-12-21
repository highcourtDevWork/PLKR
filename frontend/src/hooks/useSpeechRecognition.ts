import { useCallback, useEffect, useRef, useState } from 'react'

// The Web Speech API isn't in TypeScript's DOM types: just the parts used here.
interface RecognitionResult {
  isFinal: boolean
  0: { transcript: string }
}
interface RecognitionEvent {
  resultIndex: number
  results: ArrayLike<RecognitionResult>
}
interface Recognition {
  lang: string
  continuous: boolean
  interimResults: boolean
  onresult: ((event: RecognitionEvent) => void) | null
  onend: (() => void) | null
  onerror: ((event: { error: string }) => void) | null
  start: () => void
  stop: () => void
}
type RecognitionConstructor = new () => Recognition

function recognitionClass(): RecognitionConstructor | undefined {
  const w = window as unknown as { SpeechRecognition?: RecognitionConstructor; webkitSpeechRecognition?: RecognitionConstructor }
  return w.SpeechRecognition ?? w.webkitSpeechRecognition
}

/**
 * Dictation with the browser's speech recognition (Chrome and Edge send the audio to their speech service).
 * `onText` receives each finished phrase; `interim` is the phrase being spoken.
 */
export function useSpeechRecognition(onText: (text: string) => void, language = navigator.language || 'en-US') {
  const supported = typeof window !== 'undefined' && recognitionClass() !== undefined
  const [listening, setListening] = useState(false)
  const [interim, setInterim] = useState('')
  const [error, setError] = useState<string | null>(null)
  const recognition = useRef<Recognition | null>(null)
  const onTextRef = useRef(onText)
  useEffect(() => {
    onTextRef.current = onText
  })

  const stop = useCallback(() => recognition.current?.stop(), [])

  const start = useCallback(() => {
    const Ctor = recognitionClass()
    if (!Ctor) return
    const r = new Ctor()
    r.lang = language
    r.continuous = true
    r.interimResults = true
    r.onresult = (event) => {
      let pending = ''
      for (let i = event.resultIndex; i < event.results.length; i++) {
        const result = event.results[i]
        if (result.isFinal) onTextRef.current(result[0].transcript.trim())
        else pending += result[0].transcript
      }
      setInterim(pending)
    }
    r.onerror = (event) => setError(event.error === 'not-allowed' ? 'Microphone access was blocked.' : `Speech recognition stopped (${event.error}).`)
    r.onend = () => {
      setListening(false)
      setInterim('')
    }
    recognition.current = r
    setError(null)
    setListening(true)
    r.start()
  }, [language])

  useEffect(() => () => recognition.current?.stop(), [])

  return { supported, listening, interim, error, start, stop }
}
