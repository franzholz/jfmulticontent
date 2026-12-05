TYPO3 extension jfmulticontent
==============================

The extension jfmulticontent is maintained for TYPO3 14.x and PHP 8.2 - 8.5.

Upgrade Wizards & Migration
---------------------------

**Upgrade from TYPO3 v12/v13 (Plugin CType Migration):**
In TYPO3 v14, the plugin has been migrated from ``CType = list`` / ``list_type = jfmulticontent_pi1`` to its own dedicated ``CType = jfmulticontent_plugin``.
Please run the Upgrade Wizard **"Migrate jfmulticontent plugin from list_type to CType"** (``jfmulticontentPluginListTypeToCTypeUpdate``) in the TYPO3 Install Tool / Maintenance module. It is only shown if legacy records still exist.

**Upgrade from a version < 2.10:**
For upgrades from a version < 2.10, the FlexForm upgrade script must be executed
once in the Install Tool. It is only visible if this task is still required.
All the flexform sheet names must have a leading ``s_``. This transformation is
done in the update script. The extension ``typo3db_legacy`` must be
installed for the upgrade to work. When upgrading from a very old version
< 2 of this extension some more modifications are required, which have
been only available from the Extension Manager UPDATE script of older TYPO3 versions. This is not available in the current upgrade scripts.

Third Party Extensions
----------------------

Any support for the TYPO3 extension ``t3jquery`` has
been dropped.

You can use the extension ``lib_jquery``. In this case its
``jquery-x.min.js`` library will be used automatically.

The extension ``patchlayout`` is recommended to be installed in order to
allow the internal column number ``-1``.

Contributions
-------------

Any contributions are welcome. Just create an issue or better write a
patch and create a pull request.

TSConfig Requirement
--------------------

You must set Page TSconfig with one page id like this:

Example:
^^^^^^^^

.. code-block:: typoscript

   TCEFORM.tt_content.tx_jfmulticontent_contents.PAGE_TSCONFIG_ID = 17

The starting point page record for the plugin does not exist any more in
TYPO3. A ``###PAGE_TSCONFIG_IDLIST###`` run with multiple page ids is not
supported at the moment.

Content Plugin Wizard
~~~~~~~~~~~~~~~~~~~~~

In TYPO3 v13/v14, the ``Configuration/page.tsconfig`` is loaded automatically for the new content element wizard (under the **"Plugins"** tab as **"Multiple Content"**). You no longer need to manually include a static Page TSconfig file in the page properties.

Sponsors
--------

The Booklet has been sponsored by `made in nature WERBEAGENTUR <https://www.made-in-nature.de/leistungen/typo3>`_.
