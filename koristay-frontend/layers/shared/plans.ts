// Laravel enforces these in app/Enums/TenantPlan.php. tests/plans.integration.ts compares the two.
export const planLimits = {
  starter: { properties: 1, units: 3, staff: 3 },
  professional: { properties: 5, units: 15, staff: 15 },
  business: { properties: 15, units: 50, staff: null },
} as const
export const trialDays = 30
