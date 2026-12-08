import { breadcrumbs, JsonLd, meta } from '@/lib/seo'

export async function generateMetadata() {
  return meta('Responsible Gambling – 18+', "Bet safely: set limits, spot the signs of a gambling problem, and find free, confidential help in Nigeria and online.", '/responsible-gambling')
}

export default function Page() {
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], ['Responsible Gambling', '/responsible-gambling']])} />
      <section className="card prose" style={{ marginTop: 0 }}>
        <div>
          <h1 className="h1">Responsible Gambling</h1>
          <p>FootballPredict is for adults aged 18 and over. Our predictions are for information and entertainment. Betting always carries risk, and no tip is guaranteed.</p>
          <h2 style={{ marginTop: 24 }}>Bet within your limits</h2>
          <ul>
            <li>Decide how much you can afford to lose before you bet, and stop when it&apos;s gone.</li>
            <li>Never chase losses with bigger bets.</li>
            <li>Never borrow money, or use money meant for rent, food or school fees, to bet.</li>
            <li>Use the deposit limits and self-exclusion tools in your bookmaker account.</li>
            <li>Take breaks. Betting should never feel like a job or a way out of debt.</li>
          </ul>
          <h2 style={{ marginTop: 24 }}>Signs betting may be a problem</h2>
          <ul>
            <li>You bet more than you planned, or more than you can afford.</li>
            <li>You borrow, sell things or hide your betting to keep going.</li>
            <li>You feel anxious, low or irritable when you&apos;re not betting.</li>
            <li>Betting is causing arguments, debts or trouble at work or school.</li>
          </ul>
          <h2 style={{ marginTop: 24 }}>Where to get help (free and confidential)</h2>
          <table className="mini-table" style={{ marginTop: 10 }}>
            <thead><tr><th style={{ textAlign: 'left' }}>Service</th><th style={{ textAlign: 'left' }}>How to reach it</th></tr></thead>
            <tbody>
              <tr><td style={{ whiteSpace: 'normal' }}>African Responsible Gaming Network (ARGN) helpline, Nigeria</td><td style={{ textAlign: 'left' }}><a href="tel:0800004384357">0800-0043-84357</a> (toll-free)</td></tr>
              <tr><td style={{ whiteSpace: 'normal' }}>Gambling Therapy (Gordon Moody): free online support worldwide, including Nigeria, Kenya and Ghana</td><td style={{ textAlign: 'left' }}><a href="https://www.gamblingtherapy.org" rel="noopener">gamblingtherapy.org</a></td></tr>
            </tbody>
          </table>
          <p>If you&apos;re worried about someone else&apos;s betting, these services can help you too.</p>
        </div>
      </section>
    </main>
  )
}
