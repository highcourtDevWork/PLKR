import { useState } from 'react'
import { Link } from 'react-router'
import { SelectField, TextField } from '@/components/ui/fields'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { useDebouncedValue } from '@/hooks/useDebouncedValue'
import type { VocabularyFilters } from '../api/english'
import { Pager } from '../components/Pager'
import { WordCard } from '../components/WordCard'
import { useVocabulary } from '../hooks/useEnglish'
import { DOMAIN_LABELS } from '../types'

/** /english/vocabulary: every word, with search and filters. */
export default function VocabularyPage() {
  const [search, setSearch] = useState('')
  const q = useDebouncedValue(search.trim())
  const [domain, setDomain] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState({ key: '', value: 1 })
  // A filter change goes back to page 1.
  const filterKey = `${q}|${domain}|${status}`
  const current = page.key === filterKey ? page.value : 1

  const { data, isPending, isError, error, refetch, isPlaceholderData } = useVocabulary({
    q: q || undefined,
    domain: (domain || undefined) as VocabularyFilters['domain'],
    status: (status || undefined) as VocabularyFilters['status'],
    page: current,
  })

  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <Link to="/english" className="text-sm font-semibold hover:underline">
          ← English
        </Link>
        <h1 className="text-3xl font-extrabold tracking-tight">Vocabulary</h1>
      </header>
      <div className="grid gap-4 sm:grid-cols-3">
        <TextField label="Search" type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Word or meaning" />
        <SelectField label="Area" value={domain} onChange={(e) => setDomain(e.target.value)}>
          <option value="">All areas</option>
          {Object.entries(DOMAIN_LABELS).map(([value, label]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </SelectField>
        <SelectField label="Status" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">All words</option>
          <option value="unseen">Not met yet</option>
          <option value="new">New</option>
          <option value="learning">Learning</option>
          <option value="known">Known</option>
        </SelectField>
      </div>
      {isPending ? (
        <div className="h-40 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        <EmptyState title="No matching words" description="Try another word or filter." />
      ) : (
        <div className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
          <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {data.data.map((word) => (
              <WordCard key={word.id} word={word} />
            ))}
          </ul>
          <Pager page={current} lastPage={data.meta.last_page} onPage={(value) => setPage({ key: filterKey, value })} />
        </div>
      )}
    </div>
  )
}
