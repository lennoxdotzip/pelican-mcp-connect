<?php

namespace LaGameTV\McpConnect\Access;

enum ServerAccess: string
{
    /** Everything the user can open, including servers added later. */
    case All = 'all';

    /** Only servers the user owns or is a subuser of; leaves out what an admin sees through the role. */
    case Own = 'own';

    case Selected = 'selected';
}
