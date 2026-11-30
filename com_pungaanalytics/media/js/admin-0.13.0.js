/**
 * Binds administrator maintenance actions after the dashboard has rendered.
 * @return {void}
 */
const initialiseMaintenanceActions = () =>
{
	document.querySelectorAll('[data-pa-dashboard-task]').forEach((button) =>
	{
		button.addEventListener('click', () =>
		{
			const confirmation = button.dataset.paConfirm || '';

			if (confirmation !== '' && !window.confirm(confirmation))
			{
				return;
			}

			Joomla.submitbutton(button.dataset.paDashboardTask);
		});
	});

};

if (document.readyState === 'loading')
{
	document.addEventListener('DOMContentLoaded', initialiseMaintenanceActions);
}
else
{
	initialiseMaintenanceActions();
}
