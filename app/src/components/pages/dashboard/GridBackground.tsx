// Grid background with gradient fade effect
export function GridBackground() {
  return (
    <div className="absolute inset-0 overflow-hidden pointer-events-none opacity-50">
      {/* Grid pattern */}
      <div
        className="absolute inset-0"
        style={{
          backgroundImage: `
            linear-gradient(to right, rgba(226, 232, 240, 0.5) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(226, 232, 240, 0.5) 1px, transparent 1px)
          `,
          backgroundSize: '24px 24px',
        }}
      />
      {/* Gradient fade overlay */}
      <div
        className="absolute inset-0"
        style={{
          background: 'linear-gradient(to bottom, transparent 0%, rgba(249, 250, 251, 0.5) 30%, rgb(249, 250, 251) 60%)',
        }}
      />
      {/* Soft color accent in top left */}
      <div className="absolute -top-20 -left-20 w-80 h-80 bg-gradient-to-br from-purple-200/30 to-brand-200/30 rounded-full blur-3xl" />
      {/* Soft color accent in top right */}
      <div className="absolute -top-10 right-20 w-60 h-60 bg-gradient-to-bl from-cyan-200/20 to-purple-200/20 rounded-full blur-3xl" />
    </div>
  );
}
