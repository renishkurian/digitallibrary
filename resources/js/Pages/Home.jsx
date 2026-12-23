import { Head, Link, usePage } from '@inertiajs/react';
import { BookOpen, Flame, Library } from 'lucide-react';
import Cover from '@/Components/Cover';
import { Rail } from '@/Components/ComicTile';
import ShelfCard from '@/Components/ShelfCard';
import { Empty, Progress, Section } from '@/Components/ui';
import { fmtDate, fmtTime, plural } from '@/lib/util';

export default function Home({ continueReading, latest, added, saved, shelves, today }) {
    const user = usePage().props.auth.user;
    const resume = continueReading[0];
    const lead = resume ?? latest[0] ?? added[0];
    const rest = continueReading.slice(1);

    return (
        <>
            <Head title="Home" />
            <h1 className="sr-only">Home</h1>
            {!lead && <Empty icon={Library} title="The library is empty">{user?.is_admin ? 'Upload a PDF or run a sync from Manage library.' : 'Comics will show up here once they are added.'}</Empty>}

            {lead && (
                <div className="mb-9 grid gap-3 sm:mb-12 lg:grid-cols-[1fr_20rem] lg:gap-5">
                    <section className="flex items-stretch gap-4 rounded-2xl bg-brand p-4 text-brand-ink sm:gap-8 sm:p-7" aria-label={resume ? 'Continue reading' : 'Latest issue'}>
                        <Link href={route('comics.show', lead.id)} tabIndex={-1} aria-hidden="true" className="aspect-[3/4] w-[34%] max-w-[13rem] shrink-0 self-center overflow-hidden rounded-lg"><Cover comic={lead} eager /></Link>
                        <div className="flex min-w-0 flex-1 flex-col justify-center">
                            <p className="font-semibold">{resume ? 'Pick up where you left off' : 'Latest issue'}</p>
                            <h2 className="display display-title mt-2 line-clamp-4 text-[clamp(1.4rem,5.5vw,3rem)]"><Link href={route('comics.show', lead.id)}>{lead.title}</Link></h2>
                            <p className="mt-2 text-[15px] sm:text-base">{resume ? `Page ${resume.progress.page}${resume.pages ? ` of ${resume.pages}` : ''}` : [lead.shelf, fmtDate(lead.date)].filter(Boolean).join(' · ')}</p>
                            {resume && <div className="mt-3 h-2 max-w-sm overflow-hidden rounded-full bg-brand-ink/20"><div className="h-full rounded-full bg-brand-ink" style={{ width: `${Math.max(3, resume.progress.percent)}%` }} /></div>}
                            <Link href={`${route('comics.show', lead.id)}#read`} className="btn mt-4 self-start bg-brand-ink px-5 text-white hover:bg-brand-ink/85"><BookOpen size={18} />{resume ? 'Continue' : 'Read'}</Link>
                        </div>
                    </section>

                    {today ? (
                        <Link href={route('reading-stats')} className="panel flex flex-col justify-center gap-3 p-4 hover:border-muted sm:p-6">
                            <div className="flex items-baseline justify-between gap-3 lg:block">
                                <p className="font-semibold text-muted">Read today</p>
                                <p className="lg:mt-2"><span className="display text-2xl lg:text-4xl">{fmtTime(today.seconds)}</span><span className="text-muted"> of {today.goal} min</span></p>
                            </div>
                            <Progress label="Daily goal" percent={Math.min(100, Math.round((today.seconds / 60 / today.goal) * 100))} className="h-2" />
                            <p className="flex items-center gap-1.5 text-[15px]"><Flame size={18} className="text-accent" />{today.streak ? `${plural(today.streak, 'day')} in a row` : 'Read today to start a streak'}</p>
                        </Link>
                    ) : (
                        <div className="panel flex flex-col justify-center gap-3 p-4 sm:p-6">
                            <p className="text-lg font-bold">Keep your place</p>
                            <p className="text-muted">Sign in to pick up on any device, save comics for later and track your reading.</p>
                            <Link href="/login" className="btn btn-plain self-start">Sign in</Link>
                        </div>
                    )}
                </div>
            )}

            {rest.length > 0 && <Section title="Continue reading" href={route('comics.index', { status: 'reading' })}><Rail comics={rest} resume eager /></Section>}
            {latest.length > 0 && <Section title="Latest issues" href={route('comics.index')}><Rail comics={latest} /></Section>}
            {saved.length > 0 && <Section title="Read later" href={route('lists.index')} linkText="All lists"><Rail comics={saved} /></Section>}
            {shelves.length > 0 && (
                <Section title="Shelves" href={route('shelves.index')}>
                    <div className="rail -mx-4 px-4 pb-2 pt-1 sm:mx-0 sm:grid sm:grid-cols-3 sm:px-0 lg:grid-cols-4">
                        {shelves.map((s) => <ShelfCard key={s.id} shelf={s} className="w-[72vw] max-w-[19rem] shrink-0 sm:w-auto sm:max-w-none" />)}
                    </div>
                </Section>
            )}
            {added.length > 0 && <Section title="Recently added" href={route('comics.index', { sort: 'added' })}><Rail comics={added} /></Section>}
        </>
    );
}
