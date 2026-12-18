import type { WorkspaceSection } from '../types/workspace'
export const workspaceSections: WorkspaceSection[] = [
  { name: 'Properti', key: 'properties', permission: 'properties.view' },
  { name: 'Unit', key: 'units', permission: 'units.view' },
  { name: 'Reservasi', key: 'bookings', permission: 'bookings.view' },
  { name: 'Kalender', key: 'calendar', permission: 'bookings.view' },
  { name: 'Tamu', key: 'guests', permission: 'bookings.view' },
  { name: 'Pustaka foto', key: 'media', permission: 'units.view' },
  { name: 'Website', key: 'website', permission: 'website.view' },
  { name: 'Staf', key: 'staff', permission: 'staff.view' },
  { name: 'Undangan', key: 'staff/invitations', permission: 'staff.view' },
  { name: 'Role', key: 'roles', permission: 'roles.view' },
  { name: 'Pengaturan', key: 'settings', permission: 'settings.view' },
  { name: 'Aktivitas', key: 'activity-logs', permission: 'activity-logs.view' },
]
export const platformSections: WorkspaceSection[] = [
  { name: 'Tenant', key: 'tenants', permission: '' },
  { name: 'Aktivitas', key: 'activity-logs', permission: '' },
]
