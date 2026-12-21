import { Badge } from '@/components/ui/Badge'

export function ScoreBadge({ score }: { score: number | null }) {
  if (score === null) return <Badge>No feedback yet</Badge>
  return <Badge tone={score >= 80 ? 'emerald' : score >= 60 ? 'amber' : 'rose'}>{score}/100</Badge>
}
