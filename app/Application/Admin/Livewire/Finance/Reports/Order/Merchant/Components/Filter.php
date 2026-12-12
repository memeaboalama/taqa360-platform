<?php

namespace Application\Admin\Livewire\Finance\Reports\Order\Merchant\Components;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\Admin\Actions\Dashboard\City\FetchSingleCityAction;
use App\Domain\Admin\Actions\Dashboard\District\FetchSingleDistrictAction;
use App\Domain\AppBase\Actions\Location\FetchCitiesAction;
use App\Domain\AppBase\Models\Location\Distract;
use App\Domain\AppBase\Actions\CashBack\FetchCashBackAction;
use App\Domain\MarketPlace\Actions\Dashboard\Branch\FetchBranchAction;
use App\Domain\MarketPlace\Actions\Dashboard\Branch\FetchSingleBranchAction;
use App\Domain\MarketPlace\Actions\Dashboard\Employee\FetchEmployessAction;
use App\Domain\MarketPlace\Actions\Dashboard\Employee\FetchSingleEmployeeAction;
use Domain\Admin\Actions\Dashboard\Merchant\FetchMerchants;
use Illuminate\Support\Collection;
use Livewire\Component;

class Filter extends Component
{
    public $status = null;
    public $date = null;
    public $to_date = null;
    public bool $to_date_visible = false;
    public $date_condition = null;
    public $branch_name = null;
    public $merchant_company_name = null;
    public $city_name = null;
    public $cashBack_name = null;
    public $cashBack_id = null;
    public $district_name = null;
    public $branch_id = null;
    public $merchant_id = null;
    public $city_id = null;
    public string $citySearch = '';
    public int $cityPage = 1;
    public bool $hasMoreCities = false;
    public $district_id = null;
    public string $districtSearch = '';
    public int $districtPage = 1;
    public bool $hasMoreDistricts = false;
    public Collection $statuses;
    public $branches, $employees, $merchants,$cashBack;
    public array $cities = [];
    public array $districts = [];
    public array $filters = [];

    protected $listeners = [
        'refreshMerchantFilter',
        'removeMerchantFilter',
        'removeStatusFilter',
        'removeBranchFilter',
        'removeDateFilter',
        'removeCityFilter',
        'removeDistrictFilter',
        'removeCashBackFilter',
        'getBetweenDates'];

    public function mount(
        FetchMerchants      $fetchMerchants,
        FetchCitiesAction   $fetchCitiesAction,
        FetchCashBackAction $fetcCashBackAction)
    {
        $this->date_condition = "equal";
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->branches = collect();
        $this->employees = collect();
        $this->loadCityPage($fetchCitiesAction);
        $this->merchants = $fetchMerchants->fetchCollection();
        $this->cashBack = $fetcCashBackAction->handle();
    }

    private function loadCityPage(FetchCitiesAction $fetchCitiesAction, bool $append = false): void
    {
        $citiesPage = $fetchCitiesAction->handle([
            'include_inactive' => true,
            'paginated' => true,
            'per_page' => 25,
            'page' => $this->cityPage,
            'page_name' => 'merchant_report_city_filter_page',
            'search' => $this->citySearch,
        ]);
        $cities = collect($citiesPage->items())
            ->map(static fn ($city) => [
                'id' => $city->id,
                'title' => $city->title,
            ])
            ->all();

        $this->hasMoreCities = $citiesPage->hasMorePages();
        $this->cities = $append
            ? array_merge($this->cities, $cities)
            : $cities;
    }

    public function updatedCitySearch(): void
    {
        $this->cityPage = 1;
        $this->loadCityPage(resolve(FetchCitiesAction::class));
    }

    public function loadMoreCities(): void
    {
        if (!$this->hasMoreCities) return;
        $this->cityPage++;
        $this->loadCityPage(resolve(FetchCitiesAction::class), true);
    }

    private function loadDistrictPage(bool $append = false): void
    {
        if (!$this->city_id) {
            $this->districts = [];
            $this->hasMoreDistricts = false;
            return;
        }

        $query = Distract::query()->where('city_id', (int) $this->city_id);
        $search = trim($this->districtSearch);
        if ($search !== '') {
            $locales = array_unique([app()->getLocale(), 'ar', 'en']);
            $query->where(function ($query) use ($locales, $search) {
                foreach ($locales as $locale) {
                    $query->orWhere('title->' . $locale, 'like', '%' . $search . '%');
                }
            });
        }

        $districtsPage = $query->paginate(
            25,
            ['id', 'title'],
            'merchant_report_district_filter_page',
            $this->districtPage
        );
        $districts = collect($districtsPage->items())
            ->map(static fn (Distract $district) => [
                'id' => $district->id,
                'title' => $district->title,
            ])
            ->all();

        $this->hasMoreDistricts = $districtsPage->hasMorePages();
        $this->districts = $append
            ? array_merge($this->districts, $districts)
            : $districts;
    }

    public function updatedDistrictSearch(): void
    {
        $this->districtPage = 1;
        $this->loadDistrictPage();
    }

    public function loadMoreDistricts(): void
    {
        if (!$this->hasMoreDistricts) return;
        $this->districtPage++;
        $this->loadDistrictPage(true);
    }

    public function selectCity($cityId): void
    {
        $this->city_id = $cityId ?: null;
        $this->district_id = null;
        $this->district_name = null;
        $this->districtSearch = '';
        $this->districtPage = 1;
        $this->filters['district_id'] = null;
        $this->loadDistrictPage();
    }

    public function resetSearch(): void
    {
        $this->emit('resetSearch');
    }

    public function filterStatus(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->filters['status'] = $this->status;
        $this->emit('refreshOrderReport', $this->filters);
    }
    public function filterCashBack(): void
    {
        $this->cashBack_name = $this->cashBack
            ->firstWhere('id', $this->cashBack_id)
            ?->name;
        $this->filters['cash_back_id'] = $this->cashBack_id;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function removeCashBackFilter(FetchCashBackAction $fetchCashBackAction): void
    {
        $this->cashBack_id = null;
        $this->cashBack_name = null;
        $this->cashBack = $fetchCashBackAction->handle();
        $this->filters['cash_back_id'] = null;
        $this->emit('refreshOrderReport', $this->filters);
    }
    public function removeStatusFilter(): void
    {
        $this->status = null;
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->filters['status'] = null;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function refreshMerchantFilter(FetchBranchAction $fetchBranchAction
        , FetchEmployessAction $fetchEmployeesAction, int|null $merchantId = null, string|null $company_name = null): void
    {
        $this->merchant_id = $merchantId;
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->merchant_company_name = $company_name ?? null;
        $this->branches = $fetchBranchAction->handle($this->merchant_id);
        $this->employees = $fetchEmployeesAction->getByMerchant($this->merchant_id);
        $this->filters['merchant_id'] = $this->merchant_id;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function removeMerchantFilter(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->merchant_id = null;
        $this->merchant_company_name = null;
        $this->filters['merchant_id'] = null;
        $this->emit('resetSearch');
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function filterBranch(FetchSingleBranchAction $fetchSingleBranchAction): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        if ($this->branch_id == "") {
            $this->branch_id = null;
        }

        $this->branch_name = $fetchSingleBranchAction
            ->handle($this->branch_id)
            ->title ?? null;
        $this->filters['merchant_branch_id'] = $this->branch_id;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function removeBranchFilter(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->branch_id = null;
        $this->branch_name = null;
        $this->filters['merchant_branch_id'] = null;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function filterCity(FetchSingleCityAction $fetchSingleCityAction): void
    {
        if ($this->city_id == "") {
            $this->city_id = null;
        }


        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->city_name = $fetchSingleCityAction
            ->handle($this->city_id)
            ?->title ?? null;

        $this->district_id = null;
        $this->district_name = null;
        $this->filters['district_id'] = null;
        $this->districtPage = 1;
        $this->loadDistrictPage();
        $this->filters['city_id'] = $this->city_id;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function removeCityFilter(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->city_id = null;
        $this->city_name = null;
        $this->district_id = null;
        $this->district_name = null;
        $this->citySearch = '';
        $this->cityPage = 1;
        $this->loadCityPage(resolve(FetchCitiesAction::class));
        $this->districtSearch = '';
        $this->districtPage = 1;
        $this->districts = [];
        $this->hasMoreDistricts = false;
        $this->filters['city_id'] = null;
        $this->filters['district_id'] = null;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function filterDistrict(FetchSingleDistrictAction $fetchSingleDistrictAction): void
    {
        if ($this->district_id == "") {
            $this->district_id = null;
        }

        $this->statuses = collect(MerchantOrderStatuses::cases());

        if ($this->district_id && (!$this->city_id || !Distract::query()
            ->whereKey($this->district_id)
            ->where('city_id', (int) $this->city_id)
            ->exists())) {
            $this->district_id = null;
            $this->district_name = null;
            $this->filters['district_id'] = null;
        }

        $this->district_name = $fetchSingleDistrictAction
            ->handle($this->district_id)
            ?->title ?? null;

        $this->filters['district_id'] = $this->district_id;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function removeDistrictFilter(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->district_id = null;
        $this->district_name = null;
        $this->districtSearch = '';
        $this->districtPage = 1;
        $this->loadDistrictPage();
        $this->filters['district_id'] = null;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function filterDate(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->filters['date_condition'] =  $this->date_condition;
        $this->filters['date'] =  $this->date;
        $this->filters['to_date'] =  $this->to_date;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function removeDateFilter(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        $this->date_condition = "equal";
        $this->date = null;
        $this->to_date = null;
        $this->filters['date_condition'] = null;
        $this->filters['date'] = null;
        $this->filters['to_date'] = null;
        $this->emit('refreshOrderReport', $this->filters);
    }

    public function getBetweenDates(): void
    {
        $this->statuses = collect(MerchantOrderStatuses::cases());
        if ($this->date_condition == "between")
        {
            $this->to_date_visible = true;
        }else{
            $this->to_date_visible = false;
        }
    }

    public function render()
    {
        return view('admin::livewire.finance.reports.order.merchant.components.filter');
    }
}
