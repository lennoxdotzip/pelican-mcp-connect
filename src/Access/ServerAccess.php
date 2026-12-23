<?php

namespace LennoxDotZip\McpConnect\Access;

use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

enum ServerAccess: string
{
    /** Everything the user can open, including servers added later. */
    case All = 'all';

    /** Only servers the user owns or is a subuser of; leaves out what an admin sees through the role. */
    case Own = 'own';

    case Selected = 'selected';

    /**
     * The servers this leaves of the ones the user can open. The panel's own query is only used to
     * find the ids: PostgreSQL refuses to sort it, because it is a "distinct on".
     *
     * @param  list<int>  $selected
     * @return Builder<Server>
     */
    public function servers(User $user, array $selected = []): Builder
    {
        $accessible = $this === self::Own ? $user->directAccessibleServers() : $user->accessibleServers();
        $query = Server::query()->whereIn('servers.id', $accessible->select('servers.id'));

        return $this === self::Selected ? $query->whereIn('servers.id', $selected) : $query;
    }
}
