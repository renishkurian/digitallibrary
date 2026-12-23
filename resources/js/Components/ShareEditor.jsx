import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { Field } from '@/Components/ui';

/** Who can see one item. `routes` names the four share/revoke routes; `item` stays live through page props. */
export default function ShareEditor({ item, people, roles, users, allRoles, routes }) {
    const opts = { preserveScroll: true, preserveState: true };
    const block = (label, has, all, addRoute, dropRoute, key, name) => {
        const left = all.filter((o) => !has.some((h) => h.id === o.id));
        return (
            <div>
                <Field label={label}>{(a) => (
                    <select {...a} className="field" value="" disabled={!left.length} onChange={(e) => e.target.value && router.post(route(addRoute, item.id), { [key]: e.target.value }, opts)}>
                        <option value="">{left.length ? 'Choose…' : 'Everyone already has access'}</option>{left.map((o) => <option key={o.id} value={o.id}>{name(o)}</option>)}
                    </select>
                )}</Field>
                <div className="mt-2 flex flex-wrap gap-2">{has.map((h) => <button key={h.id} type="button" className="chip" aria-label={`Remove access for ${h.name}`} onClick={() => router.delete(route(dropRoute, [item.id, h.id]), opts)}>{h.name}<X size={16} /></button>)}</div>
            </div>
        );
    };
    return (
        <div className="space-y-6">
            {block('Share with a person', people, users, routes[0], routes[1], 'user_id', (u) => `${u.name} (${u.email})`)}
            {block('Share with a role', roles, allRoles, routes[2], routes[3], 'role_id', (r) => r.name)}
        </div>
    );
}
