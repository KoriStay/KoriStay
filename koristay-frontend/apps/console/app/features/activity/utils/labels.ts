export function activityLabel(event: string): string {
  return event === 'staff.removed' ? 'Staf dikeluarkan dari workspace' : event
}
