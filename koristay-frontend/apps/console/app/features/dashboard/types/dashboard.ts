export interface Dashboard {
  today: { date: string; timezone: string }[]
  properties: { total: number; active: number } | null
  units: { total: number; published: number } | null
  bookings: {
    pending: number
    proofs_waiting?: number
    arrivals_today: number
    arrivals_waiting: number
    departures_today: number
    departures_waiting: number
    in_house: number
    occupied_units: number
    occupancy_rate: number | null
  } | null
}
export interface OverviewEntry {
  id: string | number
  title: string
  subtitle: string
  status?: string
  guest?: boolean
}
export interface OverviewBoard {
  key: string
  name: string
  total: number
  entries: OverviewEntry[]
}
