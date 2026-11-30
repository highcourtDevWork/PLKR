import { Badge, type BadgeTone } from '@/components/ui/Badge'
import { RISKS, stateLabel, type ItemType, type Risk, type ScheduleState } from '../types'

const stateTones: Record<ScheduleState, BadgeTone> = { new: 'indigo', learning: 'amber', review: 'emerald', relearning: 'rose' }
const riskTones: Record<Risk, BadgeTone> = { low: 'emerald', medium: 'amber', high: 'rose' }

export function StateBadge({ state }: { state: ScheduleState }) {
  return <Badge tone={stateTones[state]}>{stateLabel(state)}</Badge>
}

export function RiskBadge({ risk }: { risk: Risk | null }) {
  if (!risk) return <span className="text-xs text-slate-400">–</span>
  return <Badge tone={riskTones[risk]}>{RISKS.find((r) => r.value === risk)?.label}</Badge>
}

export function ItemTypeBadge({ type }: { type: ItemType }) {
  return <Badge tone={type === 'flashcard' ? 'indigo' : 'slate'}>{type === 'flashcard' ? 'Flashcard' : 'Question'}</Badge>
}
