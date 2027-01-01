<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePetRequest;
use App\Http\Requests\UpdatePetRequest;
use App\Services\PetPhoto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Illuminate\View\View;

class PetController extends Controller
{
    public function index(Request $request): View
    {
        // ログイン中の会員のペットを新しい順に取得する
        $pets = $request->user()->pets()->latest('created_at')->orderByDesc('id')->paginate(10);

        return view('pets.index', compact('pets'));
    }

    public function create(): View
    {
        return view('pets.create');
    }

    public function show(Request $request, int $pet): View
    {
        $pet = $request->user()->pets()->findOrFail($pet);

        return view('pets.show', compact('pet'));
    }

    public function edit(Request $request, int $pet): View
    {
        $pet = $request->user()->pets()->findOrFail($pet);

        return view('pets.edit', compact('pet'));
    }

    public function update(UpdatePetRequest $request, int $pet): RedirectResponse
    {
        $ownedPets = $request->user()->pets();
        $ownedPet = $ownedPets->findOrFail($pet);
        $data = Arr::only($request->validated(), [
            'name', 'breed', 'gender', 'birthday', 'weight', 'personality', 'food', 'allergy',
            'vaccine_date', 'vaccine_expires_at', 'medication_notes',
        ]);

        $photo = $request->file('photo');
        if ($photo === null) {
            $ownedPet->update($data);
        } else {
            $disk = Storage::disk('local');
            $filename = $photo->hashName();
            $newPath = 'pet-photos/'.$filename;

            try {
                $stored = $disk->putFileAs('pet-photos', $photo, $filename);
            } catch (Throwable $exception) {
                report($exception);
                $stored = false;
            }

            if ($stored === false) {
                $this->deletePetPhoto($disk, $newPath, $pet);
                throw ValidationException::withMessages(['photo' => '写真を保存できませんでした。もう一度お試しください。']);
            }

            try {
                $oldPath = $ownedPet->getConnection()->transaction(function () use ($request, $pet, $data, $newPath) {
                    $currentPet = $request->user()->pets()->lockForUpdate()->findOrFail($pet);
                    $oldPath = $currentPet->photo_path;
                    if (! $currentPet->update($data + ['photo_path' => $newPath])) {
                        throw new \RuntimeException('Could not update the pet photo.');
                    }

                    return $oldPath;
                });
            } catch (Throwable $exception) {
                $this->deletePetPhoto($disk, $newPath, $pet);
                throw $exception;
            }

            if ($oldPath !== null && $oldPath !== $newPath) {
                $this->deletePetPhoto($disk, $oldPath, $pet);
            }
        }

        return redirect()->route('pets.show', $ownedPet)->with('success', 'ペット情報を更新しました。');
    }

    private function deletePetPhoto(Filesystem $disk, string $path, int $petId): void
    {
        $context = ['pet_id' => $petId, 'path' => $path];

        try {
            if ($disk->delete($path)) {
                return;
            }
        } catch (Throwable $exception) {
            $context['exception'] = $exception;
        }

        Log::warning('Could not delete a pet photo from the local disk.', $context);
    }

    public function store(StorePetRequest $request): RedirectResponse
    {
        $data = Arr::except($request->validated(), ['photo']);
        $path = null;

        // 写真は非公開ディスクに自動生成した名前で保存する
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('pet-photos', 'local');
            if ($path === false) {
                throw ValidationException::withMessages(['photo' => '写真を保存できませんでした。もう一度お試しください。']);
            }
            $data['photo_path'] = $path;
        }

        try {
            // 検証済みの項目をログイン中の会員に紐づける
            $request->user()->pets()->create($data);
        } catch (Throwable $exception) {
            // 登録に失敗したら今回保存した写真だけを削除する
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return redirect()->route('pets.index')->with('success', 'ペットを登録しました。');
    }

    public function destroy(Request $request, int $pet): RedirectResponse
    {
        $ownedPet = $request->user()->pets()->findOrFail($pet);
        $ownedPet->delete();

        return redirect()->route('pets.index')->with('success', 'ペットを削除しました。');
    }

    public function photo(Request $request, int $pet, PetPhoto $photo): StreamedResponse
    {
        // 所有者のペットだけを探し、削除済みも除外する
        return $photo->response($request->user()->pets()->findOrFail($pet));
    }

}
