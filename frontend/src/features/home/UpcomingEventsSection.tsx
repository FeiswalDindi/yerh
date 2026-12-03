import { useEffect, useState } from 'react';
import { CalendarDays, MapPin } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useDemo } from '../../app/useDemo';
import { laravelModeEnabled } from '../../config/laravel';
import { sessionPath } from '../../domain/community';
import { isPublishedSession } from '../../domain/events';
import {
  engagementRepository,
  type EventRecord,
} from '../../services/laravel-engagement-repository';
import { SectionHeading } from '../../shared/SectionHeading';

function formatEventDate(value: string): string {
  const normalized =
    value.includes('T') && !value.endsWith('Z') && !/[+-]\d\d:\d\d$/.test(value)
      ? `${value}+03:00`
      : value;
  const parsed = Date.parse(normalized);
  if (!Number.isFinite(parsed)) return value;
  return new Date(parsed).toLocaleString('en-KE', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Africa/Nairobi',
  });
}

function LaravelUpcomingEventsSection() {
  const [events, setEvents] = useState<EventRecord[] | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    void engagementRepository
      .events(controller.signal)
      .then((feed) => {
        if (controller.signal.aborted) return;
        const now = Date.now();
        const published = (feed.events ?? []).filter(
          (item) => item.status === 'published' && !item.archived,
        );
        const upcoming = published
          .filter((item) => {
            const ts = Date.parse(
              item.starts_at.includes('T') && !/[Z+-]/.test(item.starts_at.slice(10))
                ? `${item.starts_at}+03:00`
                : item.starts_at,
            );
            return Number.isFinite(ts) ? ts >= now : true;
          })
          .sort((a, b) => Date.parse(a.starts_at) - Date.parse(b.starts_at));
        const selected = upcoming.length > 0 ? upcoming : published.slice(0, 3);
        setEvents(selected.slice(0, 3));
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setEvents([]);
        }
      });
    return () => controller.abort();
  }, []);

  if (events === null) return null;

  return (
    <section className="home-section" aria-label="Upcoming events">
      <SectionHeading title="Upcoming events" link="/events" label="View all events" />
      {events.length > 0 ? (
        <div className="updates-card-grid">
          {events.map((event) => (
            <article key={event.id} className="update-item-card">
              <time className="update-date" dateTime={event.starts_at}>
                <CalendarDays
                  size={13}
                  aria-hidden="true"
                  style={{ verticalAlign: '-2px', marginRight: '5px' }}
                />
                {formatEventDate(event.starts_at)}
              </time>
              <h3 className="update-title">
                <Link to={`/events/${encodeURIComponent(event.slug)}`}>{event.title}</Link>
              </h3>
              <p>
                <MapPin
                  size={13}
                  aria-hidden="true"
                  style={{ verticalAlign: '-2px', marginRight: '4px' }}
                />
                {event.venue || (event.venue_type === 'virtual' ? 'Online session' : 'TBA')}
              </p>
            </article>
          ))}
        </div>
      ) : (
        <div className="home-section-empty">
          <p>
            No upcoming workshops or events are scheduled right now. Check back soon or explore past
            sessions.
          </p>
        </div>
      )}
    </section>
  );
}

function DemoUpcomingEventsSection() {
  const { state } = useDemo();
  const now = Date.now();
  const events = state.sessions
    .filter(
      (event) =>
        isPublishedSession(event) &&
        event.status === 'upcoming' &&
        event.startsAt &&
        Date.parse(event.startsAt) > now,
    )
    .sort((first, second) => Date.parse(first.startsAt!) - Date.parse(second.startsAt!))
    .slice(0, 3);
  if (!events.length) return null;
  return (
    <section className="home-section" aria-label="Upcoming events">
      <SectionHeading title="Upcoming events" link="/events" label="View all events" />
      <div className="updates-card-grid">
        {events.map((event) => (
          <article key={event.id} className="update-item-card">
            <time className="update-date" dateTime={event.startsAt!}>
              {new Date(event.startsAt!).toLocaleString('en-KE', {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: event.timezone,
              })}
            </time>
            <h3 className="update-title">
              <Link to={sessionPath(event.id)}>{event.title}</Link>
            </h3>
            <p>{event.venue}</p>
          </article>
        ))}
      </div>
    </section>
  );
}

export function UpcomingEventsSection() {
  return laravelModeEnabled ? <LaravelUpcomingEventsSection /> : <DemoUpcomingEventsSection />;
}
