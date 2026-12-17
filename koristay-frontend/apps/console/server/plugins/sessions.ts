import fsLite from 'unstorage/drivers/fs-lite'

export default defineNitroPlugin((nitro) => {
  const { sessionDir } = useRuntimeConfig()
  // An empty directory setting keeps sessions in memory, where a restart signs everyone out.
  if (sessionDir) useStorage().mount('sessions', fsLite({ base: sessionDir }))
  const sweep = () => sweepSessions().catch(() => console.error('Session cleanup failed'))
  const timer = setInterval(sweep, 60 * 60 * 1000)
  nitro.hooks.hook('close', () => clearInterval(timer))
  void sweep()
})
