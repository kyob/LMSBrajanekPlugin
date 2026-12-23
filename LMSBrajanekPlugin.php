<?php

/*
 * LMS version 1.11-git
 *
 *  Copyright (C) 2026 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 */

/**
 * LMSBrajanekPlugin
 *
 * Natrętne powiadomienie o przeterminowanych (niezamkniętych) wydarzeniach
 * z terminarza na stronie startowej (welcome).
 */
class LMSBrajanekPlugin extends LMSPlugin
{

    const PLUGIN_NAME = 'LMSBrajanekPlugin';
    const PLUGIN_DESCRIPTION = 'Natrętne powiadomienie o przeterminowanych, niezamkniętych wydarzeniach z terminarza na stronie startowej, z wymuszaniem informacji zwrotnej przy zamykaniu i powodu przy przełożeniu.';
    const PLUGIN_DB_VERSION = '2026122300';
    const PLUGIN_AUTHOR = 'kyob';
    const PLUGIN_DIRECTORY_NAME = 'LMSBrajanekPlugin';

    public function registerHandlers()
    {
        $this->handlers = array(
            'smarty_initialized' => array(
                'class' => 'BrajanekHandler',
                'method' => 'smartyInit',
            ),
            'welcome_on_load' => array(
                'class' => 'BrajanekHandler',
                'method' => 'welcomeOnLoad',
            ),
            'welcome_before_module_display' => array(
                'class' => 'BrajanekHandler',
                'method' => 'welcomeBrajanek',
            ),
            'eventedit_on_load' => array(
                'class' => 'BrajanekHandler',
                'method' => 'eventeditOnLoad',
            ),
            'eventedit_validation_before_submit' => array(
                'class' => 'BrajanekHandler',
                'method' => 'eventeditValidation',
            ),
            'eventedit_after_submit' => array(
                'class' => 'BrajanekHandler',
                'method' => 'eventeditAfterSubmit',
            ),
            'eventlist_on_load' => array(
                'class' => 'BrajanekHandler',
                'method' => 'eventMoveOnLoad',
            ),
            'eventschedule_on_load' => array(
                'class' => 'BrajanekHandler',
                'method' => 'eventMoveOnLoad',
            ),
        );
    }
}
